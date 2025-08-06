<?php
/**
 * Kakwanga Islamic Relief - Donation Processing Script
 * Handles donation form submissions and payment processing
 */

// Start session and error reporting
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Database configuration
require_once 'config/database.php';
require_once 'includes/functions.php';
require_once 'includes/email.php';

// Set response header
header('Content-Type: application/json');

// Only allow POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

try {
    // Validate and sanitize input data
    $donation_data = validateDonationData($_POST);
    
    if (!$donation_data['valid']) {
        http_response_code(400);
        echo json_encode([
            'success' => false, 
            'message' => 'Validation failed',
            'errors' => $donation_data['errors']
        ]);
        exit;
    }
    
    // Database connection
    $pdo = getDatabaseConnection();
    
    // Generate unique donation ID
    $donation_id = generateDonationId();
    
    // Prepare donation data for database
    $data = $donation_data['data'];
    
    // Calculate final amount
    $amount = ($data['amount_type'] === 'custom') ? 
              floatval($data['custom_amount']) : 
              floatval($data['preset_amount']);
    
    // Insert donation record
    $sql = "INSERT INTO donations (
        donation_id, donation_type, campaign, amount, frequency, 
        first_name, last_name, email, phone, address, city, country,
        payment_method, anonymous, newsletter, dedication, dedication_type,
        dedication_name, comments, status, created_at
    ) VALUES (
        :donation_id, :donation_type, :campaign, :amount, :frequency,
        :first_name, :last_name, :email, :phone, :address, :city, :country,
        :payment_method, :anonymous, :newsletter, :dedication, :dedication_type,
        :dedication_name, :comments, 'pending', NOW()
    )";
    
    $stmt = $pdo->prepare($sql);
    $result = $stmt->execute([
        ':donation_id' => $donation_id,
        ':donation_type' => $data['donation_type'],
        ':campaign' => $data['campaign'] ?? '',
        ':amount' => $amount,
        ':frequency' => $data['frequency'],
        ':first_name' => $data['first_name'],
        ':last_name' => $data['last_name'],
        ':email' => $data['email'],
        ':phone' => $data['phone'] ?? '',
        ':address' => $data['address'] ?? '',
        ':city' => $data['city'] ?? '',
        ':country' => $data['country'] ?? '',
        ':payment_method' => $data['payment_method'],
        ':anonymous' => isset($data['anonymous']) ? 1 : 0,
        ':newsletter' => isset($data['newsletter']) ? 1 : 0,
        ':dedication' => isset($data['dedication']) ? 1 : 0,
        ':dedication_type' => $data['dedication_type'] ?? '',
        ':dedication_name' => $data['dedication_name'] ?? '',
        ':comments' => $data['comments'] ?? ''
    ]);
    
    if (!$result) {
        throw new Exception('Failed to save donation record');
    }
    
    // Process payment based on method
    $payment_result = processPayment($donation_id, $data['payment_method'], $amount, $data);
    
    if ($payment_result['success']) {
        // Update donation status
        updateDonationStatus($pdo, $donation_id, 'completed', $payment_result['transaction_id']);
        
        // Send confirmation emails
        sendDonationConfirmation($donation_id, $data, $amount);
        sendDonationNotification($donation_id, $data, $amount);
        
        // Subscribe to newsletter if requested
        if (isset($data['newsletter']) && $data['newsletter']) {
            subscribeToNewsletter($data['email'], $data['first_name'] . ' ' . $data['last_name']);
        }
        
        // Success response
        echo json_encode([
            'success' => true,
            'message' => 'Donation processed successfully',
            'donation_id' => $donation_id,
            'redirect_url' => $payment_result['redirect_url'] ?? null
        ]);
        
    } else {
        // Update donation status to failed
        updateDonationStatus($pdo, $donation_id, 'failed', null, $payment_result['error']);
        
        // Return error
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => 'Payment processing failed: ' . $payment_result['error']
        ]);
    }
    
} catch (Exception $e) {
    // Log error
    error_log('Donation processing error: ' . $e->getMessage());
    
    // Return error response
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'An error occurred while processing your donation. Please try again.'
    ]);
}

/**
 * Validate donation form data
 */
function validateDonationData($post_data) {
    $errors = [];
    $data = [];
    
    // Required fields validation
    $required_fields = [
        'donation_type' => 'Donation type is required',
        'amount_type' => 'Amount type is required',
        'frequency' => 'Frequency is required',
        'first_name' => 'First name is required',
        'last_name' => 'Last name is required',
        'email' => 'Email is required',
        'payment_method' => 'Payment method is required'
    ];
    
    foreach ($required_fields as $field => $message) {
        if (empty($post_data[$field])) {
            $errors[] = $message;
        } else {
            $data[$field] = sanitizeInput($post_data[$field]);
        }
    }
    
    // Email validation
    if (!empty($post_data['email']) && !filter_var($post_data['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Invalid email address';
    }
    
    // Amount validation
    if ($post_data['amount_type'] === 'preset') {
        if (empty($post_data['preset_amount']) || !is_numeric($post_data['preset_amount'])) {
            $errors[] = 'Please select a preset amount';
        } else {
            $data['preset_amount'] = floatval($post_data['preset_amount']);
        }
    } elseif ($post_data['amount_type'] === 'custom') {
        if (empty($post_data['custom_amount']) || !is_numeric($post_data['custom_amount']) || floatval($post_data['custom_amount']) < 1) {
            $errors[] = 'Please enter a valid custom amount (minimum $1)';
        } else {
            $data['custom_amount'] = floatval($post_data['custom_amount']);
        }
    }
    
    // Sanitize optional fields
    $optional_fields = [
        'campaign', 'phone', 'address', 'city', 'country', 
        'dedication_type', 'dedication_name', 'comments'
    ];
    
    foreach ($optional_fields as $field) {
        if (!empty($post_data[$field])) {
            $data[$field] = sanitizeInput($post_data[$field]);
        }
    }
    
    // Handle checkboxes
    $checkbox_fields = ['anonymous', 'newsletter', 'dedication'];
    foreach ($checkbox_fields as $field) {
        if (isset($post_data[$field])) {
            $data[$field] = true;
        }
    }
    
    return [
        'valid' => empty($errors),
        'errors' => $errors,
        'data' => $data
    ];
}

/**
 * Process payment based on selected method
 */
function processPayment($donation_id, $payment_method, $amount, $data) {
    switch ($payment_method) {
        case 'card':
            return processCardPayment($donation_id, $amount, $data);
            
        case 'paypal':
            return processPayPalPayment($donation_id, $amount, $data);
            
        case 'bank_transfer':
            return processBankTransfer($donation_id, $amount, $data);
            
        case 'mobile_money':
            return processMobileMoneyPayment($donation_id, $amount, $data);
            
        default:
            return [
                'success' => false,
                'error' => 'Invalid payment method'
            ];
    }
}

/**
 * Process credit/debit card payment
 */
function processCardPayment($donation_id, $amount, $data) {
    // In a real implementation, integrate with Stripe, PayPal, or other payment gateway
    // For now, return success for demonstration
    return [
        'success' => true,
        'transaction_id' => 'CARD_' . $donation_id . '_' . time(),
        'redirect_url' => '/donation-success.html?id=' . $donation_id
    ];
}

/**
 * Process PayPal payment
 */
function processPayPalPayment($donation_id, $amount, $data) {
    // In a real implementation, integrate with PayPal API
    return [
        'success' => true,
        'transaction_id' => 'PAYPAL_' . $donation_id . '_' . time(),
        'redirect_url' => '/donation-success.html?id=' . $donation_id
    ];
}

/**
 * Process bank transfer
 */
function processBankTransfer($donation_id, $amount, $data) {
    // Bank transfer requires manual verification
    return [
        'success' => true,
        'transaction_id' => 'BANK_' . $donation_id . '_' . time(),
        'redirect_url' => '/donation-pending.html?id=' . $donation_id
    ];
}

/**
 * Process mobile money payment
 */
function processMobileMoneyPayment($donation_id, $amount, $data) {
    // In a real implementation, integrate with mobile money APIs
    return [
        'success' => true,
        'transaction_id' => 'MOBILE_' . $donation_id . '_' . time(),
        'redirect_url' => '/donation-pending.html?id=' . $donation_id
    ];
}

/**
 * Update donation status in database
 */
function updateDonationStatus($pdo, $donation_id, $status, $transaction_id = null, $error_message = null) {
    $sql = "UPDATE donations SET 
            status = :status, 
            transaction_id = :transaction_id,
            error_message = :error_message,
            updated_at = NOW() 
            WHERE donation_id = :donation_id";
    
    $stmt = $pdo->prepare($sql);
    return $stmt->execute([
        ':status' => $status,
        ':transaction_id' => $transaction_id,
        ':error_message' => $error_message,
        ':donation_id' => $donation_id
    ]);
}

/**
 * Generate unique donation ID
 */
function generateDonationId() {
    return 'DON' . date('Ymd') . '_' . strtoupper(substr(uniqid(), -8));
}

/**
 * Send donation confirmation email to donor
 */
function sendDonationConfirmation($donation_id, $data, $amount) {
    $to = $data['email'];
    $subject = 'Donation Confirmation - Kakwanga Islamic Relief';
    
    $message = "
    <html>
    <head>
        <title>Donation Confirmation</title>
        <style>
            body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
            .header { background: #0F7B0F; color: white; padding: 20px; text-align: center; }
            .content { padding: 20px; }
            .amount { font-size: 24px; font-weight: bold; color: #0F7B0F; }
            .details { background: #f8f9fa; padding: 15px; margin: 20px 0; border-radius: 5px; }
        </style>
    </head>
    <body>
        <div class='header'>
            <h1>Kakwanga Islamic Relief</h1>
            <p>Thank you for your generous donation</p>
        </div>
        <div class='content'>
            <h2>Donation Confirmation</h2>
            <p>Dear {$data['first_name']} {$data['last_name']},</p>
            <p>JazakAllahu Khair! Thank you for your generous donation to Kakwanga Islamic Relief.</p>
            
            <div class='details'>
                <h3>Donation Details:</h3>
                <p><strong>Donation ID:</strong> {$donation_id}</p>
                <p><strong>Amount:</strong> <span class='amount'>$" . number_format($amount, 2) . "</span></p>
                <p><strong>Type:</strong> " . ucfirst(str_replace('_', ' ', $data['donation_type'])) . "</p>
                <p><strong>Frequency:</strong> " . ucfirst(str_replace('_', ' ', $data['frequency'])) . "</p>
                <p><strong>Date:</strong> " . date('F j, Y') . "</p>
            </div>
            
            <p>Your donation will help us continue our mission of serving vulnerable communities in Eastern Uganda through Islamic principles of compassion and justice.</p>
            
            <p>You will receive an official receipt within 24 hours. If you have any questions, please contact us at kakwangaislamicrelief@gmail.com or +256 700 922175.</p>
            
            <p>May Allah reward you abundantly for your kindness.</p>
            
            <p>Barakallahu feekum,<br>
            The Kakwanga Islamic Relief Team</p>
        </div>
    </body>
    </html>
    ";
    
    return sendEmail($to, $subject, $message);
}

/**
 * Send donation notification to admin
 */
function sendDonationNotification($donation_id, $data, $amount) {
    $to = 'kakwangaislamicrelief@gmail.com';
    $subject = 'New Donation Received - ' . $donation_id;
    
    $message = "
    New donation received on Kakwanga Islamic Relief website.
    
    Donation Details:
    - ID: {$donation_id}
    - Amount: $" . number_format($amount, 2) . "
    - Type: " . ucfirst(str_replace('_', ' ', $data['donation_type'])) . "
    - Frequency: " . ucfirst(str_replace('_', ' ', $data['frequency'])) . "
    - Campaign: " . ($data['campaign'] ?? 'General') . "
    
    Donor Information:
    - Name: {$data['first_name']} {$data['last_name']}
    - Email: {$data['email']}
    - Phone: " . ($data['phone'] ?? 'Not provided') . "
    - Country: " . ($data['country'] ?? 'Not provided') . "
    
    Payment Method: " . ucfirst(str_replace('_', ' ', $data['payment_method'])) . "
    
    Please process this donation and follow up as necessary.
    ";
    
    return sendEmail($to, $subject, $message, false);
}
?>