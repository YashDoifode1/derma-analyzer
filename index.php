<?php
require_once 'config/database.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Derma Analyzer - AI-Powered Skin Analysis</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="css/style.css">
    <style>
        .hero {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 4rem 0;
            text-align: center;
            border-radius: 0 0 50% 50% / 20px;
        }
        
        .hero h1 {
            font-size: 3rem;
            margin-bottom: 1rem;
        }
        
        .hero p {
            font-size: 1.2rem;
            margin-bottom: 2rem;
            opacity: 0.9;
        }
        
        .features {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 2rem;
            margin: 4rem 0;
        }
        
        .feature-card {
            background: white;
            padding: 2rem;
            border-radius: var(--border-radius);
            box-shadow: var(--box-shadow);
            text-align: center;
            transition: var(--transition);
        }
        
        .feature-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 16px rgba(0, 0, 0, 0.2);
        }
        
        .feature-card i {
            font-size: 3rem;
            color: var(--secondary-color);
            margin-bottom: 1rem;
        }
        
        .feature-card h3 {
            margin-bottom: 1rem;
            color: var(--primary-color);
        }
        
        .cta-buttons {
            display: flex;
            gap: 1rem;
            justify-content: center;
            margin-top: 2rem;
        }
        
        .cta-buttons .btn {
            padding: 1rem 2rem;
            font-size: 1.1rem;
        }
    </style>
</head>
<body>
    <!-- Navigation -->
    <nav class="navbar">
        <div class="nav-container">
            <a href="index.php" class="logo">
                <i class="fas fa-clinic-medical"></i>
                Derma Analyzer
            </a>
            <ul class="nav-menu">
                <li><a href="index.php" class="active">Home</a></li>
                <li><a href="#features">Features</a></li>
                <li><a href="#about">About</a></li>
                <?php if (isLoggedIn()): ?>
                    <li><a href="dashboard.php">Dashboard</a></li>
                    <li><a href="profile.php">Profile</a></li>
                    <li><a href="logout.php">Logout</a></li>
                <?php else: ?>
                    <li><a href="login.php">Login</a></li>
                    <li><a href="register.php">Register</a></li>
                <?php endif; ?>
            </ul>
        </div>
    </nav>
    
    <!-- Hero Section -->
    <section class="hero">
        <div class="container">
            <h1>AI-Powered Skin Analysis</h1>
            <p>Upload a photo and get instant, accurate skin condition analysis with personalized recommendations</p>
            <?php if (isLoggedIn()): ?>
                <a href="analyze.php" class="btn btn-primary">Start New Analysis</a>
            <?php else: ?>
                <div class="cta-buttons">
                    <a href="register.php" class="btn btn-primary">Get Started</a>
                    <a href="login.php" class="btn" style="background: white; color: var(--primary-color);">Login</a>
                </div>
            <?php endif; ?>
        </div>
    </section>
    
    <!-- Features Section -->
    <div class="container" id="features">
        <div class="features">
            <div class="feature-card">
                <i class="fas fa-robot"></i>
                <h3>AI-Powered Analysis</h3>
                <p>Advanced machine learning algorithms trained on thousands of dermatological images</p>
            </div>
            <div class="feature-card">
                <i class="fas fa-history"></i>
                <h3>Track Progress</h3>
                <p>Save and compare your analysis history to monitor changes over time</p>
            </div>
            <div class="feature-card">
                <i class="fas fa-prescription-bottle"></i>
                <h3>Personalized Recommendations</h3>
                <p>Get tailored skincare advice based on your specific condition and skin type</p>
            </div>
            <div class="feature-card">
                <i class="fas fa-shield-alt"></i>
                <h3>Secure & Private</h3>
                <p>Your medical data is encrypted and stored securely with HIPAA compliance</p>
            </div>
        </div>
    </div>
    
    <!-- About Section -->
    <div class="container" id="about">
        <div class="card">
            <div class="card-header">
                <h2><i class="fas fa-info-circle"></i> About Derma Analyzer</h2>
            </div>
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 2rem; align-items: center;">
                <div>
                    <p style="margin-bottom: 1rem;">Derma Analyzer is a cutting-edge AI-powered platform designed to help individuals understand their skin conditions better. Our system uses state-of-the-art machine learning models trained on thousands of dermatological images to provide accurate preliminary diagnoses.</p>
                    <p style="margin-bottom: 1rem;">While we provide valuable insights, always remember that our tool is for informational purposes only and should not replace professional medical advice. We encourage users to consult with board-certified dermatologists for definitive diagnoses and treatment plans.</p>
                    <p><strong>Key Features:</strong></p>
                    <ul style="margin-left: 2rem;">
                        <li>Instant AI analysis of skin images</li>
                        <li>Comprehensive condition database</li>
                        <li>Personalized skincare recommendations</li>
                        <li>Analysis history tracking</li>
                        <li>Secure user accounts</li>
                    </ul>
                </div>
                <div>
                    <img src="https://images.unsplash.com/photo-1576091160399-112ba8d25d1d?ixlib=rb-1.2.1&auto=format&fit=crop&w=1350&q=80" alt="Dermatology" style="width: 100%; border-radius: var(--border-radius); box-shadow: var(--box-shadow);">
                </div>
            </div>
        </div>
    </div>
    
    <!-- Footer -->
    <footer class="footer">
        <div class="footer-content">
            <div class="footer-section">
                <h3>Derma Analyzer</h3>
                <p>AI-powered skin analysis for better dermatological health awareness.</p>
            </div>
            <div class="footer-section">
                <h3>Quick Links</h3>
                <ul>
                    <li><a href="index.php">Home</a></li>
                    <li><a href="#features">Features</a></li>
                    <li><a href="#about">About</a></li>
                    <li><a href="#">Privacy Policy</a></li>
                    <li><a href="#">Terms of Service</a></li>
                </ul>
            </div>
            <div class="footer-section">
                <h3>Contact</h3>
                <ul>
                    <li><i class="fas fa-envelope"></i> support@derma-analyzer.com</li>
                    <li><i class="fas fa-phone"></i> +1 (555) 123-4567</li>
                    <li><i class="fas fa-map-marker-alt"></i> Medical Research Center, CA</li>
                </ul>
            </div>
        </div>
        <div class="footer-bottom">
            <p>&copy; 2024 Derma Analyzer. All rights reserved. For informational purposes only.</p>
        </div>
    </footer>
    
    <script src="js/script.js"></script>
</body>
</html>