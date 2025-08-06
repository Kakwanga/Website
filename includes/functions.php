<?php
/**
 * Utility Functions for Kakwanga Islamic Relief
 */

/**
 * Sanitize input data
 * @param string $data
 * @return string
 */
function sanitizeInput($data) {
    $data = trim($data);
    $data = stripslashes($data);
    $data = htmlspecialchars($data, ENT_QUOTES, 'UTF-8');
    return $data;
}

/**
 * Validate email address
 * @param string $email
 * @return bool
 */
function validateEmail($email) {
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

/**
 * Validate phone number (basic validation)
 * @param string $phone
 * @return bool
 */
function validatePhone($phone) {
    // Remove all non-numeric characters
    $phone = preg_replace('/[^0-9+]/', '', $phone);
    // Check if it's a valid format
    return preg_match('/^[\+]?[0-9]{7,15}$/', $phone);
}

/**
 * Generate a random string
 * @param int $length
 * @return string
 */
function generateRandomString($length = 10) {
    $characters = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
    $charactersLength = strlen($characters);
    $randomString = '';
    for ($i = 0; $i < $length; $i++) {
        $randomString .= $characters[rand(0, $charactersLength - 1)];
    }
    return $randomString;
}

/**
 * Create a URL-friendly slug from a string
 * @param string $text
 * @return string
 */
function createSlug($text) {
    // Replace non letter or digits by -
    $text = preg_replace('~[^\pL\d]+~u', '-', $text);
    // Transliterate
    $text = iconv('utf-8', 'us-ascii//TRANSLIT', $text);
    // Remove unwanted characters
    $text = preg_replace('~[^-\w]+~', '', $text);
    // Trim
    $text = trim($text, '-');
    // Remove duplicate -
    $text = preg_replace('~-+~', '-', $text);
    // Lowercase
    $text = strtolower($text);
    
    if (empty($text)) {
        return 'n-a';
    }
    
    return $text;
}

/**
 * Format currency amount
 * @param float $amount
 * @param string $currency
 * @return string
 */
function formatCurrency($amount, $currency = 'USD') {
    switch ($currency) {
        case 'USD':
            return '$' . number_format($amount, 2);
        case 'UGX':
            return 'UGX ' . number_format($amount, 0);
        default:
            return $currency . ' ' . number_format($amount, 2);
    }
}

/**
 * Calculate time ago
 * @param string $datetime
 * @return string
 */
function timeAgo($datetime) {
    $time = time() - strtotime($datetime);
    
    if ($time < 60) return 'just now';
    if ($time < 3600) return floor($time/60) . ' minute' . (floor($time/60) == 1 ? '' : 's') . ' ago';
    if ($time < 86400) return floor($time/3600) . ' hour' . (floor($time/3600) == 1 ? '' : 's') . ' ago';
    if ($time < 2592000) return floor($time/86400) . ' day' . (floor($time/86400) == 1 ? '' : 's') . ' ago';
    if ($time < 31536000) return floor($time/2592000) . ' month' . (floor($time/2592000) == 1 ? '' : 's') . ' ago';
    
    return floor($time/31536000) . ' year' . (floor($time/31536000) == 1 ? '' : 's') . ' ago';
}

/**
 * Get client IP address
 * @return string
 */
function getClientIP() {
    $ipkeys = array('HTTP_CLIENT_IP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR');
    foreach ($ipkeys as $keyword) {
        if (array_key_exists($keyword, $_SERVER) && !empty($_SERVER[$keyword])) {
            $ips = preg_split("/[\s,]/", $_SERVER[$keyword], -1, PREG_SPLIT_NO_EMPTY);
            foreach ($ips as $ip) {
                if (filter_var($ip, FILTER_VALIDATE_IP, 
                    FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                    return $ip;
                }
            }
        }
    }
    return isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '0.0.0.0';
}

/**
 * Log activity to file
 * @param string $message
 * @param string $level
 */
function logActivity($message, $level = 'INFO') {
    $logFile = 'logs/activity.log';
    $timestamp = date('Y-m-d H:i:s');
    $ip = getClientIP();
    $logMessage = "[{$timestamp}] [{$level}] [{$ip}] {$message}" . PHP_EOL;
    
    // Create logs directory if it doesn't exist
    if (!file_exists('logs')) {
        mkdir('logs', 0755, true);
    }
    
    file_put_contents($logFile, $logMessage, FILE_APPEND | LOCK_EX);
}

/**
 * Validate CSRF token
 * @param string $token
 * @return bool
 */
function validateCSRFToken($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Generate CSRF token
 * @return string
 */
function generateCSRFToken() {
    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Subscribe email to newsletter
 * @param string $email
 * @param string $name
 * @return bool
 */
function subscribeToNewsletter($email, $name = '') {
    try {
        $pdo = getDatabaseConnection();
        
        $sql = "INSERT INTO newsletter_subscribers (email, name, status, subscribed_at) 
                VALUES (:email, :name, 'active', NOW()) 
                ON DUPLICATE KEY UPDATE 
                name = VALUES(name), 
                status = 'active', 
                subscribed_at = NOW()";
        
        $stmt = $pdo->prepare($sql);
        return $stmt->execute([
            ':email' => $email,
            ':name' => $name
        ]);
    } catch (PDOException $e) {
        error_log('Newsletter subscription failed: ' . $e->getMessage());
        return false;
    }
}

/**
 * Unsubscribe email from newsletter
 * @param string $email
 * @return bool
 */
function unsubscribeFromNewsletter($email) {
    try {
        $pdo = getDatabaseConnection();
        
        $sql = "UPDATE newsletter_subscribers 
                SET status = 'unsubscribed', unsubscribed_at = NOW() 
                WHERE email = :email";
        
        $stmt = $pdo->prepare($sql);
        return $stmt->execute([':email' => $email]);
    } catch (PDOException $e) {
        error_log('Newsletter unsubscription failed: ' . $e->getMessage());
        return false;
    }
}

/**
 * Get donation statistics
 * @return array
 */
function getDonationStatistics() {
    try {
        $pdo = getDatabaseConnection();
        
        $stats = [];
        
        // Total donations
        $sql = "SELECT COUNT(*) as total_donations, SUM(amount) as total_amount 
                FROM donations WHERE status = 'completed'";
        $stmt = $pdo->query($sql);
        $result = $stmt->fetch();
        $stats['total_donations'] = $result['total_donations'] ?? 0;
        $stats['total_amount'] = $result['total_amount'] ?? 0;
        
        // Donations by type
        $sql = "SELECT donation_type, COUNT(*) as count, SUM(amount) as amount 
                FROM donations WHERE status = 'completed' 
                GROUP BY donation_type";
        $stmt = $pdo->query($sql);
        $stats['by_type'] = $stmt->fetchAll();
        
        // Monthly donations (last 12 months)
        $sql = "SELECT DATE_FORMAT(created_at, '%Y-%m') as month, 
                COUNT(*) as count, SUM(amount) as amount 
                FROM donations 
                WHERE status = 'completed' 
                AND created_at >= DATE_SUB(NOW(), INTERVAL 12 MONTH)
                GROUP BY DATE_FORMAT(created_at, '%Y-%m')
                ORDER BY month";
        $stmt = $pdo->query($sql);
        $stats['monthly'] = $stmt->fetchAll();
        
        return $stats;
    } catch (PDOException $e) {
        error_log('Failed to get donation statistics: ' . $e->getMessage());
        return [];
    }
}

/**
 * Get recent news posts
 * @param int $limit
 * @return array
 */
function getRecentNews($limit = 5) {
    try {
        $pdo = getDatabaseConnection();
        
        $sql = "SELECT id, title, slug, excerpt, featured_image, published_at 
                FROM news_posts 
                WHERE status = 'published' 
                ORDER BY published_at DESC 
                LIMIT :limit";
        
        $stmt = $pdo->prepare($sql);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        
        return $stmt->fetchAll();
    } catch (PDOException $e) {
        error_log('Failed to get recent news: ' . $e->getMessage());
        return [];
    }
}

/**
 * Get upcoming events
 * @param int $limit
 * @return array
 */
function getUpcomingEvents($limit = 5) {
    try {
        $pdo = getDatabaseConnection();
        
        $sql = "SELECT id, title, slug, description, event_date, location, featured_image 
                FROM events 
                WHERE status = 'published' 
                AND event_date >= NOW() 
                ORDER BY event_date ASC 
                LIMIT :limit";
        
        $stmt = $pdo->prepare($sql);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        
        return $stmt->fetchAll();
    } catch (PDOException $e) {
        error_log('Failed to get upcoming events: ' . $e->getMessage());
        return [];
    }
}

/**
 * Validate reCAPTCHA response
 * @param string $response
 * @return bool
 */
function validateRecaptcha($response) {
    $secret = '6Lc...'; // Add your reCAPTCHA secret key here
    
    $data = array(
        'secret' => $secret,
        'response' => $response,
        'remoteip' => getClientIP()
    );
    
    $verify = curl_init();
    curl_setopt($verify, CURLOPT_URL, "https://www.google.com/recaptcha/api/siteverify");
    curl_setopt($verify, CURLOPT_POST, true);
    curl_setopt($verify, CURLOPT_POSTFIELDS, http_build_query($data));
    curl_setopt($verify, CURLOPT_RETURNTRANSFER, true);
    
    $response = curl_exec($verify);
    curl_close($verify);
    
    $result = json_decode($response, true);
    
    return isset($result['success']) && $result['success'] === true;
}

/**
 * Resize image
 * @param string $source
 * @param string $destination
 * @param int $width
 * @param int $height
 * @return bool
 */
function resizeImage($source, $destination, $width, $height) {
    $info = getimagesize($source);
    
    if (!$info) {
        return false;
    }
    
    $mime = $info['mime'];
    
    switch ($mime) {
        case 'image/jpeg':
            $image = imagecreatefromjpeg($source);
            break;
        case 'image/png':
            $image = imagecreatefrompng($source);
            break;
        case 'image/gif':
            $image = imagecreatefromgif($source);
            break;
        default:
            return false;
    }
    
    $thumb = imagecreatetruecolor($width, $height);
    
    if ($mime == 'image/png' || $mime == 'image/gif') {
        imagealphablending($thumb, false);
        imagesavealpha($thumb, true);
        $transparent = imagecolorallocatealpha($thumb, 255, 255, 255, 127);
        imagefilledrectangle($thumb, 0, 0, $width, $height, $transparent);
    }
    
    imagecopyresampled($thumb, $image, 0, 0, 0, 0, $width, $height, $info[0], $info[1]);
    
    switch ($mime) {
        case 'image/jpeg':
            imagejpeg($thumb, $destination, 90);
            break;
        case 'image/png':
            imagepng($thumb, $destination);
            break;
        case 'image/gif':
            imagegif($thumb, $destination);
            break;
    }
    
    imagedestroy($image);
    imagedestroy($thumb);
    
    return true;
}

/**
 * Upload file with validation
 * @param array $file
 * @param string $upload_dir
 * @param array $allowed_types
 * @param int $max_size
 * @return array
 */
function uploadFile($file, $upload_dir = 'uploads/', $allowed_types = ['jpg', 'jpeg', 'png', 'gif'], $max_size = 5242880) {
    if (!isset($file['error']) || is_array($file['error'])) {
        return ['success' => false, 'message' => 'Invalid file upload'];
    }
    
    switch ($file['error']) {
        case UPLOAD_ERR_OK:
            break;
        case UPLOAD_ERR_NO_FILE:
            return ['success' => false, 'message' => 'No file uploaded'];
        case UPLOAD_ERR_INI_SIZE:
        case UPLOAD_ERR_FORM_SIZE:
            return ['success' => false, 'message' => 'File too large'];
        default:
            return ['success' => false, 'message' => 'Unknown upload error'];
    }
    
    if ($file['size'] > $max_size) {
        return ['success' => false, 'message' => 'File too large'];
    }
    
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    $extension = array_search($mime, [
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'gif' => 'image/gif'
    ]);
    
    if (!in_array($extension, $allowed_types)) {
        return ['success' => false, 'message' => 'Invalid file type'];
    }
    
    if (!file_exists($upload_dir)) {
        mkdir($upload_dir, 0755, true);
    }
    
    $filename = sprintf('%s.%s', sha1_file($file['tmp_name']), $extension);
    $filepath = $upload_dir . $filename;
    
    if (!move_uploaded_file($file['tmp_name'], $filepath)) {
        return ['success' => false, 'message' => 'Failed to move uploaded file'];
    }
    
    return ['success' => true, 'filename' => $filename, 'filepath' => $filepath];
}
?>