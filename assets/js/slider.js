/* ========================================
   HERO SLIDER JAVASCRIPT
   ======================================== */

let currentSlide = 0;
let slideInterval;
const slideDelay = 5000; // 5 seconds

// Initialize slider when DOM is loaded
document.addEventListener('DOMContentLoaded', function() {
    initHeroSlider();
});

function initHeroSlider() {
    const slides = document.querySelectorAll('.slide');
    const dots = document.querySelectorAll('.dot');
    
    if (slides.length === 0) return;
    
    // Start auto-rotation
    startSlideRotation();
    
    // Pause rotation on hover
    const heroSection = document.querySelector('.hero');
    if (heroSection) {
        heroSection.addEventListener('mouseenter', stopSlideRotation);
        heroSection.addEventListener('mouseleave', startSlideRotation);
    }
    
    // Touch/swipe support for mobile
    initTouchSupport();
}

function showSlide(n) {
    const slides = document.querySelectorAll('.slide');
    const dots = document.querySelectorAll('.dot');
    
    if (slides.length === 0) return;
    
    // Wrap around if necessary
    if (n >= slides.length) currentSlide = 0;
    if (n < 0) currentSlide = slides.length - 1;
    
    // Hide all slides
    slides.forEach(slide => {
        slide.classList.remove('active');
    });
    
    // Remove active state from all dots
    dots.forEach(dot => {
        dot.classList.remove('active');
    });
    
    // Show current slide and activate corresponding dot
    if (slides[currentSlide]) {
        slides[currentSlide].classList.add('active');
    }
    
    if (dots[currentSlide]) {
        dots[currentSlide].classList.add('active');
    }
}

function changeSlide(direction) {
    currentSlide += direction;
    showSlide(currentSlide);
    
    // Reset auto-rotation timer
    stopSlideRotation();
    startSlideRotation();
}

function currentSlideIndex(n) {
    currentSlide = n - 1; // Convert from 1-based to 0-based index
    showSlide(currentSlide);
    
    // Reset auto-rotation timer
    stopSlideRotation();
    startSlideRotation();
}

// Auto-rotation functions
function startSlideRotation() {
    stopSlideRotation(); // Clear any existing interval
    slideInterval = setInterval(() => {
        currentSlide++;
        showSlide(currentSlide);
    }, slideDelay);
}

function stopSlideRotation() {
    if (slideInterval) {
        clearInterval(slideInterval);
        slideInterval = null;
    }
}

// Touch/Swipe Support
function initTouchSupport() {
    const heroSection = document.querySelector('.hero');
    if (!heroSection) return;
    
    let startX = 0;
    let startY = 0;
    let endX = 0;
    let endY = 0;
    const minSwipeDistance = 50;
    
    heroSection.addEventListener('touchstart', function(e) {
        startX = e.touches[0].clientX;
        startY = e.touches[0].clientY;
    }, { passive: true });
    
    heroSection.addEventListener('touchend', function(e) {
        endX = e.changedTouches[0].clientX;
        endY = e.changedTouches[0].clientY;
        handleSwipe();
    }, { passive: true });
    
    function handleSwipe() {
        const deltaX = endX - startX;
        const deltaY = endY - startY;
        
        // Check if horizontal swipe is greater than vertical (to avoid interfering with scroll)
        if (Math.abs(deltaX) > Math.abs(deltaY) && Math.abs(deltaX) > minSwipeDistance) {
            if (deltaX > 0) {
                // Swipe right - previous slide
                changeSlide(-1);
            } else {
                // Swipe left - next slide
                changeSlide(1);
            }
        }
    }
}

// Keyboard navigation
document.addEventListener('keydown', function(e) {
    const heroSection = document.querySelector('.hero');
    if (!heroSection) return;
    
    // Only handle keyboard navigation when hero is in view
    const heroRect = heroSection.getBoundingClientRect();
    const isHeroVisible = heroRect.top < window.innerHeight && heroRect.bottom > 0;
    
    if (isHeroVisible) {
        switch(e.key) {
            case 'ArrowLeft':
                e.preventDefault();
                changeSlide(-1);
                break;
            case 'ArrowRight':
                e.preventDefault();
                changeSlide(1);
                break;
            case ' ': // Spacebar
                e.preventDefault();
                if (slideInterval) {
                    stopSlideRotation();
                } else {
                    startSlideRotation();
                }
                break;
        }
    }
});

// Intersection Observer for performance
function initSliderObserver() {
    const heroSection = document.querySelector('.hero');
    if (!heroSection) return;
    
    const observer = new IntersectionObserver((entries) => {
        entries.forEach(entry => {
            if (entry.isIntersecting) {
                // Hero is visible, start rotation
                startSlideRotation();
            } else {
                // Hero is not visible, stop rotation to save resources
                stopSlideRotation();
            }
        });
    }, {
        threshold: 0.1
    });
    
    observer.observe(heroSection);
}

// Initialize observer for performance optimization
document.addEventListener('DOMContentLoaded', function() {
    initSliderObserver();
});

// Preload images for better performance
function preloadSliderImages() {
    const slides = document.querySelectorAll('.slide');
    
    slides.forEach(slide => {
        const bgImage = slide.style.backgroundImage;
        if (bgImage) {
            const imageUrl = bgImage.replace(/url\(['"]?(.*?)['"]?\)/, '$1');
            if (imageUrl && imageUrl !== 'none') {
                const img = new Image();
                img.src = imageUrl;
            }
        }
    });
}

// Initialize image preloading
document.addEventListener('DOMContentLoaded', function() {
    // Small delay to ensure styles are loaded
    setTimeout(preloadSliderImages, 100);
});

// Accessibility improvements
function initSliderA11y() {
    const slides = document.querySelectorAll('.slide');
    const dots = document.querySelectorAll('.dot');
    const prevBtn = document.querySelector('.prev-btn');
    const nextBtn = document.querySelector('.next-btn');
    
    // Add ARIA labels to slides
    slides.forEach((slide, index) => {
        slide.setAttribute('role', 'tabpanel');
        slide.setAttribute('aria-label', `Slide ${index + 1} of ${slides.length}`);
        slide.setAttribute('aria-hidden', index !== currentSlide ? 'true' : 'false');
    });
    
    // Add ARIA labels to dots
    dots.forEach((dot, index) => {
        dot.setAttribute('role', 'tab');
        dot.setAttribute('aria-label', `Go to slide ${index + 1}`);
        dot.setAttribute('tabindex', index === currentSlide ? '0' : '-1');
        
        // Add click handler
        dot.addEventListener('click', () => currentSlideIndex(index + 1));
        
        // Add keyboard navigation for dots
        dot.addEventListener('keydown', function(e) {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                currentSlideIndex(index + 1);
            }
        });
    });
    
    // Add ARIA labels to navigation buttons
    if (prevBtn) {
        prevBtn.setAttribute('aria-label', 'Previous slide');
        prevBtn.setAttribute('role', 'button');
    }
    
    if (nextBtn) {
        nextBtn.setAttribute('aria-label', 'Next slide');
        nextBtn.setAttribute('role', 'button');
    }
    
    // Update ARIA states when slide changes
    const originalShowSlide = showSlide;
    showSlide = function(n) {
        originalShowSlide(n);
        
        // Update slide ARIA states
        slides.forEach((slide, index) => {
            slide.setAttribute('aria-hidden', index !== currentSlide ? 'true' : 'false');
        });
        
        // Update dot ARIA states
        dots.forEach((dot, index) => {
            dot.setAttribute('tabindex', index === currentSlide ? '0' : '-1');
            dot.setAttribute('aria-selected', index === currentSlide ? 'true' : 'false');
        });
    };
}

// Initialize accessibility features
document.addEventListener('DOMContentLoaded', function() {
    initSliderA11y();
});

// Handle visibility change (pause when tab is not active)
document.addEventListener('visibilitychange', function() {
    if (document.hidden) {
        stopSlideRotation();
    } else {
        // Resume only if hero is visible
        const heroSection = document.querySelector('.hero');
        if (heroSection) {
            const heroRect = heroSection.getBoundingClientRect();
            const isHeroVisible = heroRect.top < window.innerHeight && heroRect.bottom > 0;
            
            if (isHeroVisible) {
                startSlideRotation();
            }
        }
    }
});

// Handle window focus/blur
window.addEventListener('focus', function() {
    const heroSection = document.querySelector('.hero');
    if (heroSection) {
        const heroRect = heroSection.getBoundingClientRect();
        const isHeroVisible = heroRect.top < window.innerHeight && heroRect.bottom > 0;
        
        if (isHeroVisible) {
            startSlideRotation();
        }
    }
});

window.addEventListener('blur', function() {
    stopSlideRotation();
});

// Handle reduced motion preference
function handleReducedMotion() {
    const prefersReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
    
    function setMotionPreference(e) {
        if (e.matches) {
            // User prefers reduced motion
            stopSlideRotation();
            
            // Reduce transition duration
            const slides = document.querySelectorAll('.slide');
            slides.forEach(slide => {
                slide.style.transitionDuration = '0.1s';
            });
        } else {
            // Normal motion is okay
            const slides = document.querySelectorAll('.slide');
            slides.forEach(slide => {
                slide.style.transitionDuration = '';
            });
            
            // Resume auto-rotation if hero is visible
            const heroSection = document.querySelector('.hero');
            if (heroSection) {
                const heroRect = heroSection.getBoundingClientRect();
                const isHeroVisible = heroRect.top < window.innerHeight && heroRect.bottom > 0;
                
                if (isHeroVisible) {
                    startSlideRotation();
                }
            }
        }
    }
    
    // Set initial preference
    setMotionPreference(prefersReducedMotion);
    
    // Listen for changes
    prefersReducedMotion.addEventListener('change', setMotionPreference);
}

// Initialize reduced motion handling
document.addEventListener('DOMContentLoaded', function() {
    handleReducedMotion();
});

// Error handling for slides
function handleSlideErrors() {
    const slides = document.querySelectorAll('.slide');
    
    slides.forEach((slide, index) => {
        const bgImage = slide.style.backgroundImage;
        if (bgImage) {
            const imageUrl = bgImage.replace(/url\(['"]?(.*?)['"]?\)/, '$1');
            if (imageUrl && imageUrl !== 'none') {
                const img = new Image();
                img.onerror = function() {
                    console.warn(`Failed to load slide image: ${imageUrl}`);
                    // You could set a fallback background here
                    slide.style.backgroundColor = 'var(--primary-green)';
                };
                img.src = imageUrl;
            }
        }
    });
}

// Initialize error handling
document.addEventListener('DOMContentLoaded', function() {
    handleSlideErrors();
});