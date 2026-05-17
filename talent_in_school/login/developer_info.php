<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>John Doe | Professional Web Developer & System Architect</title>
    <meta name="description" content="Expert web developer specializing in custom system design, development, and management. Let's build your next project together.">
    
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
    
    <style>
        /* ===== CSS VARIABLES & RESET ===== */
        :root {
            --primary: #4f46e5;
            --primary-dark: #4338ca;
            --secondary: #0ea5e9;
            --dark: #0f172a;
            --dark-light: #1e293b;
            --light: #f8fafc;
            --gray: #64748b;
            --gray-light: #e2e8f0;
            --success: #10b981;
            --warning: #f59e0b;
            --danger: #ef4444;
            --shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
            --shadow-lg: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
            --radius: 12px;
            --radius-lg: 20px;
            --transition: all 0.3s ease;
        }
        
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
            line-height: 1.6;
            color: var(--dark);
            background: var(--light);
            overflow-x: hidden;
        }
        
        /* ===== TYPOGRAPHY ===== */
        h1, h2, h3, h4, h5, h6 {
            font-weight: 700;
            line-height: 1.2;
            margin-bottom: 1rem;
            color: var(--dark);
        }
        
        h1 {
            font-size: 3.5rem;
            letter-spacing: -0.025em;
        }
        
        h2 {
            font-size: 2.5rem;
            position: relative;
            display: inline-block;
            margin-bottom: 2.5rem;
        }
        
        h2::after {
            content: '';
            position: absolute;
            bottom: -10px;
            left: 0;
            width: 60px;
            height: 4px;
            background: var(--primary);
            border-radius: 2px;
        }
        
        h3 {
            font-size: 1.75rem;
            margin-bottom: 1.25rem;
        }
        
        p {
            margin-bottom: 1.25rem;
            color: var(--dark-light);
        }
        
        a {
            color: var(--primary);
            text-decoration: none;
            transition: var(--transition);
        }
        
        a:hover {
            color: var(--primary-dark);
        }
        
        .container {
            width: 100%;
            max-width: 1200px;
            margin: 0 auto;
            padding: 0 2rem;
        }
        
        .section {
            padding: 5rem 0;
        }
        
        .section-title {
            text-align: center;
            margin-bottom: 4rem;
        }
        
        .section-title h2::after {
            left: 50%;
            transform: translateX(-50%);
        }
        
        .btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 14px 32px;
            background: var(--primary);
            color: white;
            border: none;
            border-radius: 50px;
            font-weight: 600;
            font-size: 1.05rem;
            cursor: pointer;
            transition: var(--transition);
            text-align: center;
            box-shadow: var(--shadow);
        }
        
        .btn:hover {
            background: var(--primary-dark);
            transform: translateY(-2px);
            box-shadow: var(--shadow-lg);
            color: white;
        }
        
        .btn-outline {
            background: transparent;
            border: 2px solid var(--primary);
            color: var(--primary);
        }
        
        .btn-outline:hover {
            background: var(--primary);
            color: white;
        }
        
        .btn-large {
            padding: 16px 40px;
            font-size: 1.15rem;
        }
        
        .btn-login {
            padding: 10px 22px;
            font-size: 0.95rem;
            background: var(--primary);
            color: #fff;
            border: 2px solid var(--primary);
        }
        
        .btn-login:hover {
            background: var(--primary);
            color: white;
        }
        
        .text-center {
            text-align: center;
        }
        
        .text-gradient {
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
            font-weight: 700;
        }
        
        /* ===== HEADER & NAVIGATION ===== */
        header {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            z-index: 1000;
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: saturate(180%) blur(20px);
            box-shadow: var(--shadow);
            padding: 1rem 0;
            transition: var(--transition);
        }
        
        header.scrolled {
            padding: 0.75rem 0;
            background: rgba(255, 255, 255, 0.98);
        }
        
        .navbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .logo {
            font-size: 1.75rem;
            font-weight: 700;
            color: var(--primary);
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        .logo i {
            font-size: 1.5rem;
        }
        
        .nav-links {
            display: flex;
            list-style: none;
            gap: 2rem;
            align-items: center;
        }
        
        .nav-links a {
            font-weight: 500;
            color: var(--dark-light);
            position: relative;
            padding: 0.5rem 0;
        }
        
        .nav-links a:hover,
        .nav-links a.active {
            color: var(--primary);
        }
        
        .nav-links a::after {
            content: '';
            position: absolute;
            bottom: 0;
            left: 0;
            width: 0;
            height: 2px;
            background: var(--primary);
            transition: var(--transition);
            border-radius: 2px;
        }
        
        .nav-links a:hover::after,
        .nav-links a.active::after {
            width: 100%;
        }
        
        /* ✅ Login Button in Header */
        .nav-login-btn {
            margin-left: 1rem;
        }
        
        .nav-toggle {
            display: none;
            background: none;
            border: none;
            font-size: 1.5rem;
            color: var(--dark);
            cursor: pointer;
        }
        
        /* ===== HERO SECTION ===== */
        .hero {
            padding: 10rem 0 6rem;
            background: linear-gradient(135deg, rgba(79, 70, 229, 0.08) 0%, rgba(14, 165, 233, 0.08) 100%);
            position: relative;
            overflow: hidden;
        }
        
        .hero::before {
            content: '';
            position: absolute;
            top: -50%;
            right: -20%;
            width: 70%;
            height: 150%;
            background: radial-gradient(circle, rgba(79, 70, 229, 0.15) 0%, transparent 70%);
            border-radius: 50%;
            z-index: 0;
        }
        
        .hero-content {
            position: relative;
            z-index: 1;
            max-width: 700px;
        }
        
        .hero h1 {
            margin-bottom: 1.5rem;
        }
        
        .hero p {
            font-size: 1.25rem;
            margin-bottom: 2.5rem;
            color: var(--dark-light);
        }
        
        .hero-buttons {
            display: flex;
            gap: 1rem;
            margin-bottom: 3rem;
            flex-wrap: wrap;
        }
        
        .hero-stats {
            display: flex;
            gap: 2.5rem;
            margin-top: 2rem;
        }
        
        .stat-item {
            text-align: center;
        }
        
        .stat-number {
            font-size: 2.5rem;
            font-weight: 700;
            color: var(--primary);
            display: block;
            margin-bottom: 0.25rem;
        }
        
        .stat-label {
            color: var(--gray);
            font-size: 0.95rem;
        }
        
        .hero-image {
            position: absolute;
            right: 5%;
            top: 50%;
            transform: translateY(-50%);
            width: 45%;
            max-width: 600px;
            border-radius: var(--radius-lg);
            box-shadow: var(--shadow-lg);
            overflow: hidden;
            border: 8px solid white;
            z-index: 1;
            display: none;
        }
        
        .hero-image img {
            width: 100%;
            height: auto;
            display: block;
            transition: var(--transition);
        }
        
        .hero-image:hover img {
            transform: scale(1.03);
        }
        
        /* ===== ABOUT SECTION ===== */
        .about-content {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 4rem;
            align-items: center;
        }
        
        .about-text h3 {
            margin-top: 1.5rem;
        }
        
        .about-image {
            position: relative;
            border-radius: var(--radius-lg);
            overflow: hidden;
            box-shadow: var(--shadow-lg);
        }
        
        .about-image img {
            width: 100%;
            height: auto;
            display: block;
            transition: var(--transition);
        }
        
        .about-image:hover img {
            transform: scale(1.05);
        }
        
        .about-highlights {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 1.5rem;
            margin-top: 2rem;
        }
        
        .highlight-item {
            display: flex;
            align-items: flex-start;
            gap: 12px;
        }
        
        .highlight-icon {
            flex-shrink: 0;
            width: 40px;
            height: 40px;
            background: rgba(79, 70, 229, 0.1);
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--primary);
            font-size: 1.1rem;
        }
        
        /* ===== SERVICES SECTION ===== */
        .services-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 2rem;
        }
        
        .service-card {
            background: white;
            border-radius: var(--radius);
            padding: 2rem;
            box-shadow: var(--shadow);
            transition: var(--transition);
            border: 1px solid var(--gray-light);
        }
        
        .service-card:hover {
            transform: translateY(-5px);
            box-shadow: var(--shadow-lg);
            border-color: rgba(79, 70, 229, 0.3);
        }
        
        .service-icon {
            width: 60px;
            height: 60px;
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            border-radius: 16px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 1.5rem;
            margin-bottom: 1.5rem;
        }
        
        .service-card h3 {
            margin-bottom: 1rem;
        }
        
        .service-card ul {
            list-style: none;
            margin-top: 1rem;
        }
        
        .service-card li {
            padding: 0.4rem 0;
            padding-left: 1.5rem;
            position: relative;
            color: var(--dark-light);
        }
        
        .service-card li::before {
            content: '✓';
            position: absolute;
            left: 0;
            color: var(--success);
            font-weight: bold;
        }
        
        /* ===== SKILLS SECTION ===== */
        .skills-container {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 2rem;
        }
        
        .skill-category {
            background: white;
            border-radius: var(--radius);
            padding: 2rem;
            box-shadow: var(--shadow);
        }
        
        .skill-category h3 {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 1.5rem;
            padding-bottom: 1rem;
            border-bottom: 1px solid var(--gray-light);
        }
        
        .skill-category h3 i {
            color: var(--primary);
        }
        
        .skill-list {
            display: flex;
            flex-wrap: wrap;
            gap: 0.75rem;
        }
        
        .skill-tag {
            background: var(--gray-light);
            color: var(--dark);
            padding: 0.4rem 1rem;
            border-radius: 50px;
            font-size: 0.9rem;
            font-weight: 500;
            transition: var(--transition);
        }
        
        .skill-tag:hover {
            background: var(--primary);
            color: white;
            transform: translateY(-2px);
        }
        
        /* ===== PORTFOLIO SECTION ===== */
        .portfolio-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 2rem;
        }
        
        .portfolio-card {
            background: white;
            border-radius: var(--radius);
            overflow: hidden;
            box-shadow: var(--shadow);
            transition: var(--transition);
        }
        
        .portfolio-card:hover {
            transform: translateY(-5px);
            box-shadow: var(--shadow-lg);
        }
        
        .portfolio-image {
            height: 200px;
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 3rem;
        }
        
        .portfolio-content {
            padding: 1.5rem;
        }
        
        .portfolio-tags {
            display: flex;
            flex-wrap: wrap;
            gap: 0.5rem;
            margin: 0.75rem 0;
        }
        
        .portfolio-tag {
            background: rgba(79, 70, 229, 0.1);
            color: var(--primary);
            padding: 0.25rem 0.75rem;
            border-radius: 50px;
            font-size: 0.8rem;
            font-weight: 500;
        }
        
        /* ===== CONTACT SECTION ===== */
        .contact-container {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 4rem;
        }
        
        .contact-info {
            display: flex;
            flex-direction: column;
            gap: 1.5rem;
        }
        
        .contact-item {
            display: flex;
            align-items: flex-start;
            gap: 15px;
        }
        
        .contact-icon {
            flex-shrink: 0;
            width: 50px;
            height: 50px;
            background: rgba(79, 70, 229, 0.1);
            border-radius: 14px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--primary);
            font-size: 1.25rem;
        }
        
        .contact-text h4 {
            margin-bottom: 0.25rem;
            font-size: 1.15rem;
        }
        
        .contact-text p, 
        .contact-text a {
            color: var(--dark-light);
            margin: 0;
        }
        
        .contact-form {
            background: white;
            border-radius: var(--radius);
            padding: 2.5rem;
            box-shadow: var(--shadow);
        }
        
        .form-group {
            margin-bottom: 1.5rem;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 0.5rem;
            font-weight: 500;
            color: var(--dark);
        }
        
        .form-control {
            width: 100%;
            padding: 14px 18px;
            border: 2px solid var(--gray-light);
            border-radius: 10px;
            font-size: 1rem;
            transition: var(--transition);
            background: white;
        }
        
        .form-control:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(79, 70, 229, 0.2);
        }
        
        textarea.form-control {
            min-height: 150px;
            resize: vertical;
        }
        
        /* ===== FOOTER ===== */
        footer {
            background: var(--dark);
            color: white;
            padding: 4rem 0 2rem;
            margin-top: 4rem;
        }
        
        .footer-content {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 2.5rem;
            margin-bottom: 2.5rem;
        }
        
        .footer-logo {
            font-size: 1.75rem;
            font-weight: 700;
            color: white;
            display: flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 1.25rem;
        }
        
        .footer-logo i {
            color: var(--secondary);
        }
        
        .footer-about p {
            color: rgba(255, 255, 255, 0.75);
            margin-bottom: 1.5rem;
        }
        
        .social-links {
            display: flex;
            gap: 12px;
        }
        
        .social-link {
            width: 40px;
            height: 40px;
            border-radius: 10px;
            background: rgba(255, 255, 255, 0.1);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 1.1rem;
            transition: var(--transition);
        }
        
        .social-link:hover {
            background: var(--primary);
            transform: translateY(-3px);
        }
        
        .footer-links h3 {
            color: white;
            font-size: 1.35rem;
            margin-bottom: 1.5rem;
            position: relative;
            padding-bottom: 0.75rem;
        }
        
        .footer-links h3::after {
            content: '';
            position: absolute;
            bottom: 0;
            left: 0;
            width: 40px;
            height: 3px;
            background: var(--primary);
            border-radius: 2px;
        }
        
        .footer-links ul {
            list-style: none;
        }
        
        .footer-links li {
            margin-bottom: 0.85rem;
        }
        
        .footer-links a {
            color: rgba(255, 255, 255, 0.75);
            transition: var(--transition);
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }
        
        .footer-links a:hover {
            color: white;
            transform: translateX(4px);
        }
        
        .footer-contact p {
            color: rgba(255, 255, 255, 0.75);
            margin-bottom: 0.75rem;
            display: flex;
            align-items: flex-start;
            gap: 10px;
        }
        
        .footer-contact i {
            color: var(--secondary);
            margin-top: 4px;
            font-size: 1.1rem;
        }
        
        .footer-bottom {
            text-align: center;
            padding-top: 2rem;
            border-top: 1px solid rgba(255, 255, 255, 0.1);
            color: rgba(255, 255, 255, 0.6);
            font-size: 0.95rem;
        }
        
        .footer-bottom a {
            color: var(--secondary);
            font-weight: 500;
        }
        
        /* ===== RESPONSIVE DESIGN ===== */
        @media (max-width: 992px) {
            h1 {
                font-size: 3rem;
            }
            
            h2 {
                font-size: 2.25rem;
            }
            
            .hero {
                padding: 8rem 0 5rem;
                text-align: center;
            }
            
            .hero-content {
                margin: 0 auto;
            }
            
            .hero-buttons {
                justify-content: center;
            }
            
            .hero-stats {
                justify-content: center;
            }
            
            .hero-image {
                display: none;
            }
            
            .about-content,
            .contact-container {
                grid-template-columns: 1fr;
                gap: 3rem;
            }
            
            .about-image {
                order: -1;
            }
            
            .section {
                padding: 4rem 0;
            }
        }
        
        @media (max-width: 768px) {
            .nav-links {
                position: fixed;
                top: 70px;
                left: 0;
                right: 0;
                background: white;
                flex-direction: column;
                padding: 2rem;
                box-shadow: var(--shadow);
                gap: 1.5rem;
                transform: translateY(-100%);
                opacity: 0;
                visibility: hidden;
                transition: var(--transition);
                z-index: 999;
            }
            
            .nav-links.active {
                transform: translateY(0);
                opacity: 1;
                visibility: visible;
            }
            
            /* ✅ Login button in mobile menu */
            .nav-login-btn {
                margin-left: 0;
                margin-top: 1rem;
                width: 100%;
                justify-content: center;
            }
            
            .nav-toggle {
                display: block;
            }
            
            .hero h1 {
                font-size: 2.5rem;
            }
            
            .hero p {
                font-size: 1.1rem;
            }
            
            .hero-buttons {
                flex-direction: column;
                align-items: center;
            }
            
            .btn-large {
                width: 100%;
                justify-content: center;
            }
            
            .section-title h2 {
                font-size: 2rem;
            }
            
            .about-highlights {
                grid-template-columns: 1fr;
            }
            
            .footer-content {
                grid-template-columns: 1fr;
                text-align: center;
            }
            
            .footer-links ul {
                display: flex;
                flex-direction: column;
                align-items: center;
            }
            
            .social-links {
                justify-content: center;
            }
            
            .footer-contact p {
                justify-content: center;
            }
        }
        
        @media (max-width: 480px) {
            h1 {
                font-size: 2.25rem;
            }
            
            h2 {
                font-size: 1.85rem;
            }
            
            .container {
                padding: 0 1.5rem;
            }
            
            .section {
                padding: 3rem 0;
            }
            
            .hero {
                padding: 6rem 0 4rem;
            }
            
            .stat-number {
                font-size: 2rem;
            }
            
            .service-card,
            .skill-category,
            .contact-form {
                padding: 1.75rem;
            }
            
            .footer {
                padding: 3rem 0 1.5rem;
            }
        }
        
        /* ===== ANIMATIONS ===== */
        @keyframes fadeInUp {
            from {
                opacity: 0;
                transform: translateY(30px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        .animate {
            animation: fadeInUp 0.6s ease forwards;
        }
        
        .animate-delay-1 { animation-delay: 0.1s; }
        .animate-delay-2 { animation-delay: 0.2s; }
        .animate-delay-3 { animation-delay: 0.3s; }
        .animate-delay-4 { animation-delay: 0.4s; }
        
        /* ===== ACCESSIBILITY ===== */
        @media (prefers-reduced-motion: reduce) {
            * {
                animation-duration: 0.01ms !important;
                animation-iteration-count: 1 !important;
                transition-duration: 0.01ms !important;
                scroll-behavior: auto !important;
            }
        }
        
        /* Focus styles for accessibility */
        a:focus-visible,
        button:focus-visible,
        .form-control:focus-visible {
            outline: 2px solid var(--primary);
            outline-offset: 2px;
        }
        
        /* Skip to content link */
        .skip-link {
            position: absolute;
            top: -40px;
            left: 0;
            background: var(--primary);
            color: white;
            padding: 8px 16px;
            z-index: 1001;
            transition: top 0.3s;
        }
        
        .skip-link:focus {
            top: 0;
        }
    </style>
</head>
<body>
    <!-- Skip to content link for accessibility -->
    <a href="#main-content" class="skip-link">Skip to main content</a>
    
    <!-- Header & Navigation -->
    <header>
        <div class="container navbar">
            <a href="#" class="logo">
                <i class="fas fa-code"></i>
                <span>New Innovation</span>
            </a>
            
            <button class="nav-toggle" id="navToggle" aria-label="Toggle navigation">
                <i class="fas fa-bars"></i>
            </button>
            
            <ul class="nav-links" id="navLinks">
                <li><a href="#home" class="active">Home</a></li>
                <li><a href="#contact">Contact</a></li>
                <li><a href="#about">About</a></li>
                <li><a href="#services">Services</a></li>
                <li><a href="#skills">Skills</a></li>
                <li><a href="#portfolio">Portfolio</a></li>
                
                <!-- ✅ Go to Login Button in Header -->
                
            </ul>
        </div>
    </header>
    
    <main id="main-content">
        <!-- Hero Section -->
        <section class="hero" id="home">
            <div class="container">
                <div class="hero-content animate">
                    <h1>Building <span class="text-gradient">Digital Solutions</span> That Drive Business Growth</h1>
                    <p>I'm a professional web developer and system architect specializing in creating robust, scalable, and user-centric applications that solve real business challenges.</p>
                    
                    <div class="hero-buttons">
                        <a href="#contact" class="btn btn-large">
                            <i class="fas fa-paper-plane"></i> Let's Work Together
                        </a>
                        <a href="#portfolio" class="btn btn-large btn-outline">
                            <i class="fas fa-briefcase"></i> View My Work
                        </a>
                    </div>
                    
                   <!-- <div class="hero-stats">
                        <div class="stat-item">
                            <span class="stat-number">50+</span>
                            <span class="stat-label">Projects Completed</span>
                        </div>
                        <div class="stat-item">
                            <span class="stat-number">35+</span>
                            <span class="stat-label">Happy Clients</span>
                        </div>
                        <div class="stat-item">
                            <span class="stat-number">5+</span>
                            <span class="stat-label">Years Experience</span>
                        </div>
                    </div>-->
                </div>
                
                <div class="hero-image animate animate-delay-1">
                    <!-- Placeholder for professional photo or project showcase -->
                    <div style="background: linear-gradient(135deg, #4f46e5, #0ea5e9); height: 100%; display: flex; align-items: center; justify-content: center; color: white; font-size: 5rem;">
                        <i class="fas fa-laptop-code"></i>
                    </div>
                </div>
            </div>
        </section>
        
        <!-- About Section -->
        <section class="section" id="about">
            <div class="container">
                <div class="section-title">
                    <h2>About Us</h2>
                </div>
                
                <div class="about-content">
                    <div class="about-text animate">
                        <h3>Transforming Ideas Into Powerful Digital Experiences</h3>
                        <p>With over 5 years of experience in full-stack development and system architecture, I help businesses and organizations build custom software solutions that streamline operations, enhance user engagement, and drive measurable results.</p>
                        
                        <p>My approach combines technical expertise with a deep understanding of business objectives. I don't just write code—I craft strategic digital solutions that align with your goals and scale with your growth.</p>
                        
                        <div class="about-highlights">
                            <div class="highlight-item">
                                <div class="highlight-icon">
                                    <i class="fas fa-bolt"></i>
                                </div>
                                <div>
                                    <strong>Fast Delivery</strong>
                                    <p>Agile development process with clear milestones and regular updates</p>
                                </div>
                            </div>
                            <div class="highlight-item">
                                <div class="highlight-icon">
                                    <i class="fas fa-shield-alt"></i>
                                </div>
                                <div>
                                    <strong>Secure Solutions</strong>
                                    <p>Security-first approach with best practices for data protection</p>
                                </div>
                            </div>
                            <div class="highlight-item">
                                <div class="highlight-icon">
                                    <i class="fas fa-sync-alt"></i>
                                </div>
                                <div>
                                    <strong>Scalable Architecture</strong>
                                    <p>Future-proof systems designed to grow with your business needs</p>
                                </div>
                            </div>
                            <div class="highlight-item">
                                <div class="highlight-icon">
                                    <i class="fas fa-headset"></i>
                                </div>
                                <div>
                                    <strong>Dedicated Support</strong>
                                    <p>Ongoing maintenance and support to ensure long-term success</p>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="about-image animate animate-delay-1">
                        <!-- Placeholder for professional photo -->
                        <div style="background: linear-gradient(135deg, #1e293b, #0f172a); height: 100%; display: flex; align-items: center; justify-content: center; color: white; font-size: 4rem;">
                            <i class="fas fa-user-tie"></i>
                        </div>
                    </div>
                </div>
            </div>
        </section>
        
        <!-- Services Section -->
        <section class="section" id="services" style="background: white;">
            <div class="container">
                <div class="section-title">
                    <h2>Our Services</h2>
                </div>
                
                <div class="services-grid">
                    <div class="service-card animate">
                        <div class="service-icon">
                            <i class="fas fa-code"></i>
                        </div>
                        <h3>Custom Web Development</h3>
                        <p>Tailored web applications built with modern frameworks to meet your specific business requirements and user needs.</p>
                        <ul>
                            <li>Responsive frontend development</li>
                            <li>Robust backend architecture</li>
                            <li>API integration & development</li>
                            <li>Database design & optimization</li>
                        </ul>
                    </div>
                    
                    <div class="service-card animate animate-delay-1">
                        <div class="service-icon">
                            <i class="fas fa-server"></i>
                        </div>
                        <h3>System Architecture & Management</h3>
                        <p>End-to-end system design, deployment, and management solutions that ensure reliability, security, and scalability.</p>
                        <ul>
                            <li>Cloud infrastructure setup</li>
                            <li>DevOps & CI/CD pipelines</li>
                            <li>Performance monitoring</li>
                            <li>Security audits & hardening</li>
                        </ul>
                    </div>
                    
                    <div class="service-card animate animate-delay-2">
        <div class="service-icon"><i class="fas fa-palette"></i></div>
        <h3>Graphic Design & Branding</h3>
        <p>Eye-catching visual identities and marketing materials that communicate your brand story and engage your target audience effectively.</p>
        <ul>
            <li>Logo & Brand Identity Design</li>
            <li>Marketing Materials & Print Design</li>
            <li>Social Media Graphics & Content</li>
            <li>UI/UX Mockups & Prototyping</li>
        </ul>
    </div>
    
    
                    
                    
                </div>
            </div>
        </section>
        
        <!-- Skills Section 
        <section class="section" id="skills">
            <div class="container">
                <div class="section-title">
                    <h2>Technical Skills</h2>
                </div>
                
                <div class="skills-container">
                    <div class="skill-category animate">
                        <h3><i class="fas fa-laptop-code"></i> Frontend Development</h3>
                        <div class="skill-list">
                            <span class="skill-tag">HTML5 & CSS3</span>
                            <span class="skill-tag">JavaScript (ES6+)</span>
                            <span class="skill-tag">React & Next.js</span>
                            <span class="skill-tag">Vue.js & Nuxt</span>
                            <span class="skill-tag">TypeScript</span>
                            <span class="skill-tag">Tailwind CSS</span>
                            <span class="skill-tag">Responsive Design</span>
                            <span class="skill-tag">Web Accessibility</span>
                        </div>
                    </div>
                    
                    <div class="skill-category animate animate-delay-1">
                        <h3><i class="fas fa-database"></i> Backend Development</h3>
                        <div class="skill-list">
                            <span class="skill-tag">PHP & Laravel</span>
                            <span class="skill-tag">Node.js & Express</span>
                            <span class="skill-tag">Python & Django</span>
                            <span class="skill-tag">RESTful APIs</span>
                            <span class="skill-tag">GraphQL</span>
                            <span class="skill-tag">MySQL & PostgreSQL</span>
                            <span class="skill-tag">MongoDB</span>
                            <span class="skill-tag">Redis</span>
                        </div>
                    </div>
                    
                    <div class="skill-category animate animate-delay-2">
                        <h3><i class="fas fa-cloud"></i> DevOps & Infrastructure</h3>
                        <div class="skill-list">
                            <span class="skill-tag">AWS & Azure</span>
                            <span class="skill-tag">Docker & Kubernetes</span>
                            <span class="skill-tag">CI/CD Pipelines</span>
                            <span class="skill-tag">Linux Server Management</span>
                            <span class="skill-tag">Nginx & Apache</span>
                            <span class="skill-tag">Git & GitHub Actions</span>
                            <span class="skill-tag">Monitoring & Logging</span>
                            <span class="skill-tag">Security Best Practices</span>
                        </div>
                    </div>
                    
                    <div class="skill-category animate animate-delay-3">
                        <h3><i class="fas fa-tools"></i> Tools & Methodologies</h3>
                        <div class="skill-list">
                            <span class="skill-tag">Agile & Scrum</span>
                            <span class="skill-tag">Test-Driven Development</span>
                            <span class="skill-tag">Figma & Adobe XD</span>
                            <span class="skill-tag">Postman & Insomnia</span>
                            <span class="skill-tag">Jest & Cypress</span>
                            <span class="skill-tag">Webpack & Vite</span>
                            <span class="skill-tag">SEO Optimization</span>
                            <span class="skill-tag">Performance Tuning</span>
                        </div>
                    </div>
                </div>
            </div>
        </section>-->
        
        <!-- Portfolio Section -->
        <section class="section" id="portfolio" style="background: white;">
            <div class="container">
                <div class="section-title">
                    <h2>Featured Projects</h2>
                </div>
                
                <div class="portfolio-grid">
                    <div class="portfolio-card animate">
                        <div class="portfolio-image">
                            <i class="fas fa-hospital"></i>
                        </div>
                        <div class="portfolio-content">
                            <h3>HealthCare Management System</h3>
                            <p>A comprehensive platform for hospitals to manage patient records, appointments, and billing with role-based access control.</p>
                            <div class="portfolio-tags">
                                <span class="portfolio-tag">Laravel</span>
                                
                                <span class="portfolio-tag">MySQL</span>
                                <span class="portfolio-tag">AWS</span>
                            </div>
                            <a href="#" class="btn btn-outline" style="margin-top: 1rem; padding: 10px 20px; font-size: 0.95rem;">
                                View Case Study <i class="fas fa-arrow-right" style="margin-left: 5px;"></i>
                            </a>
                        </div>
                    </div>
                    
                    <div class="portfolio-card animate animate-delay-1">
                        <div class="portfolio-image">
                            <i class="fas fa-shopping-cart"></i>
                        </div>
                        <div class="portfolio-content">
                            <h3>E-Commerce Platform</h3>
                            <p>Scalable online store with inventory management, payment processing, and real-time analytics dashboard for business owners.</p>
                            <div class="portfolio-tags">
                                <span class="portfolio-tag">React</span>
                                <span class="portfolio-tag">Node.js</span>
                                <span class="portfolio-tag">MongoDB</span>
                                <span class="portfolio-tag">Stripe API</span>
                            </div>
                            <a href="#" class="btn btn-outline" style="margin-top: 1rem; padding: 10px 20px; font-size: 0.95rem;">
                                View Case Study <i class="fas fa-arrow-right" style="margin-left: 5px;"></i>
                            </a>
                        </div>
                    </div>
                    
                    <div class="portfolio-card animate animate-delay-2">
                        <div class="portfolio-image">
                            <i class="fas fa-graduation-cap"></i>
                        </div>
                        <div class="portfolio-content">
                            <h3>Education Management System</h3>
                            <p>End-to-end solution for schools to manage students, courses, grades, and communications with parents and teachers.</p>
                            <div class="portfolio-tags">
                                <span class="portfolio-tag">PHP</span>
                                <span class="portfolio-tag">Bootstrap</span>
                                
                            </div>
                            <a href="#" class="btn btn-outline" style="margin-top: 1rem; padding: 10px 20px; font-size: 0.95rem;">
                                View Case Study <i class="fas fa-arrow-right" style="margin-left: 5px;"></i>
                            </a>
                        </div>
                    </div>
                </div>
                
               <!-- <div class="text-center" style="margin-top: 3rem;">
                    <a href="#" class="btn">
                        <i class="fas fa-folder-open"></i> View All Projects
                    </a>
                </div>-->
            </div>
        </section>
        
        <!-- Contact Section -->
        <section class="section" id="contact">
            <div class="container">
                <div class="section-title">
                    <h2>Let's Work Together</h2>
                </div>
                
                <div class="contact-container">
                    <div class="contact-info animate">
                        <!--<div class="contact-item">
                            <div class="contact-icon">
                                <i class="fas fa-envelope"></i>
                            </div>
                            <div class="contact-text">
                                <h4>Email</h4>
                                <p><a href="mailto:barakawhite81@gmail.com">barakawhite81@gmail.com</a></p>
                               
                            </div>
                        </div>-->
                                              <!-- WhatsApp Item -->
    <div class="contact-item">
    <div class="contact-icon">
        <a href="https://api.whatsapp.com/send?phone=255695571796&text=Hello,%20I%20found%20your%20portfolio%20and%20would%20like%20to%20connect."><i class="fab fa-whatsapp"></i></a> 
    </div>
    <div class="contact-text">
        <h4>WhatsApp</h4>
        <p>
            <a href="https://api.whatsapp.com/send?phone=255695571796&text=Hello,%20I%20found%20your%20portfolio%20and%20would%20like%20to%20connect." 
               target="_blank" 
               rel="noopener noreferrer"
               style="color: inherit; font-weight: 500;">
                +255 695 571 796
            </a>
        </p>
        <p>Chat directly for quick responses</p>
    </div>
</div>
                        <div class="contact-item">
        <div class="contact-icon">
            <a href="https://www.instagram.com/barakasylivest"><i class="fab fa-instagram"></i></a>
        </div>
        <div class="contact-text">
            <h4>Instagram</h4>
            <p><a href="https://www.instagram.com/barakasylivest/" target="_blank" rel="noopener noreferrer">@barakasylivest</a></p>
            <p>Follow for updates & portfolio</p>
        </div>
    </div>
   
                        
                        <div class="contact-item">
                            <div class="contact-icon">
                                <i class="fas fa-map-marker-alt"></i>
                            </div>
                            <div class="contact-text">
                                <h4>Location</h4>
                                <p>Dar es salaam, Tanzania</p>
                                <p>Remote work available worldwide</p>
                            </div>
                        </div>
                        
                        <div class="contact-item">
                            <div class="contact-icon">
                                <i class="fas fa-clock"></i>
                            </div>
                            <div class="contact-text">
                                <h4>Response Time</h4>
                                <p>Within 24 hours for new inquiries</p>
                                <p>Priority support for existing clients</p>
                            </div>
                        </div>
                    </div>
                    
                    <div class="contact-form animate animate-delay-1">
                        <form id="contactForm">
                            <div class="form-group">
                                <label for="name">Full Name *</label>
                                <input type="text" id="name" name="name" class="form-control" required placeholder="Your name">
                            </div>
                            
                            <div class="form-group">
                                <label for="email">Email Address *</label>
                                <input type="email" id="email" name="email" class="form-control" required placeholder="your.email@example.com">
                            </div>
                            
                            <!-- ✅ NEW: Phone Number Input -->
                            <div class="form-group">
                                <label for="phone">Phone Number *</label>
                                <input type="tel" id="phone" name="phone" class="form-control" required 
                                       pattern="[0-9+\s\-]{7,15}" 
                                       placeholder="your phone"
                                       title="Please enter a valid phone number (7-15 digits)">
                            </div>
                            
                            <div class="form-group">
                                <label for="project">Project Type</label>
                                <select id="project" name="project" class="form-control">
                                    <option value="">Select a project type</option>
                                    <option value="web">Custom Web Application</option>
                                    <option value="mobile">Mobile App Development</option>
                                    <option value="system">System Architecture & Management</option>
                                    <option value="consulting">Technical Consulting</option>
                                    <option value="other">Other / Not Sure</option>
                                </select>
                            </div>
                            
                            <div class="form-group">
                                <label for="message">Project Details *</label>
                                <textarea id="message" name="message" class="form-control" required placeholder="Tell me about your project goals, timeline, and budget..."></textarea>
                            </div>
                            
                            <button type="submit" class="btn btn-large" style="width: 100%;">
                                <i class="fas fa-paper-plane"></i> Send Message
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </section>
    </main>
    
    <!-- Footer with Contact Information -->
    <footer>
        <div class="container">
            <div class="footer-content">
                <div class="footer-about">
                    <div class="footer-logo">
                        <i class="fas fa-code"></i>
                        <span>newInnovation</span>
                    </div>
                    <p>Professional web development and system architecture services for businesses ready to scale their digital presence.</p>
                    <div class="social-links">
                        <a href="https://instagram.com/barakaslivest" target="_blank" class="social-link" aria-label="Instagram"><i class="fab fa-instagram"></i></a>
                    </div>
                </div>
                
               
                
                <div class="footer-links">
                    <h3>Services</h3>
                    <ul>
                        <li><a href="#services"><i class="fas fa-chevron-right"></i> Web Development</a></li>
                        <li><a href="#services"><i class="fas fa-chevron-right"></i> System Architecture</a></li>
                        <li><a href="#services"><i class="fas fa-chevron-right"></i> Graphic Designing</a></li>
                        <li><a href="#services"><i class="fas fa-chevron-right"></i> Mobile Apps</a></li>

                        
                    </ul>
                </div>
                
                <div class="footer-contact">
                    <h3>Contact Information</h3>
                    
                    <p><i class="fas fa-phone"></i> <a href="tel:+255798411194" style="color: rgba(255,255,255,0.85);">+25598411194</a></p>
                    <p><i class="fas fa-phone"></i> <a href="tel:+255695571796" style="color: rgba(255,255,255,0.85);">+255695571796</a></p>
                    <p><i class="fas fa-envelope"></i> <a href="barakawhite81@gmail.com" style="color: rgba(255,255,255,0.85);">barakawhite81@gmail.com</a></p>
                    <p><i class="fas fa-map-marker-alt"></i>Dar es salaam, Tanzania</p>
                    <p><i class="fas fa-clock"></i> Response within 24 hours</p>
                </div>
            </div>
            
          <!--  <div class="footer-bottom">
                <p>&copy; <span id="currentYear"></span> DevStudio. All rights reserved. | Designed & Developed with <i class="fas fa-heart" style="color: #ef4444;"></i> by John Doe</p>
                <p style="margin-top: 8px; font-size: 0.9rem;">
                    <a href="#">Privacy Policy</a> • 
                    <a href="#">Terms of Service</a> • 
                    <a href="#">Cookie Policy</a>
                </p>
            </div>-->
        </div>
    </footer>
    
    <script>
        // Set current year in footer
        document.getElementById('currentYear').textContent = new Date().getFullYear();
        
        // Mobile navigation toggle
        const navToggle = document.getElementById('navToggle');
        const navLinks = document.getElementById('navLinks');
        
        navToggle.addEventListener('click', () => {
            navLinks.classList.toggle('active');
            const icon = navToggle.querySelector('i');
            if (navLinks.classList.contains('active')) {
                icon.classList.remove('fa-bars');
                icon.classList.add('fa-times');
                navToggle.setAttribute('aria-expanded', 'true');
            } else {
                icon.classList.remove('fa-times');
                icon.classList.add('fa-bars');
                navToggle.setAttribute('aria-expanded', 'false');
            }
        });
        
        // Close mobile menu when clicking a link
        document.querySelectorAll('.nav-links a').forEach(link => {
            link.addEventListener('click', () => {
                navLinks.classList.remove('active');
                const icon = navToggle.querySelector('i');
                icon.classList.remove('fa-times');
                icon.classList.add('fa-bars');
                navToggle.setAttribute('aria-expanded', 'false');
            });
        });
        
        // Header scroll effect
        window.addEventListener('scroll', () => {
            const header = document.querySelector('header');
            if (window.scrollY > 50) {
                header.classList.add('scrolled');
            } else {
                header.classList.remove('scrolled');
            }
        });
        
        // Smooth scrolling for anchor links
        document.querySelectorAll('a[href^="#"]').forEach(anchor => {
            anchor.addEventListener('click', function(e) {
                e.preventDefault();
                const targetId = this.getAttribute('href');
                if (targetId === '#') return;
                
                const targetElement = document.querySelector(targetId);
                if (targetElement) {
                    window.scrollTo({
                        top: targetElement.offsetTop - 80,
                        behavior: 'smooth'
                    });
                }
            });
        });
        
        // ✅ Form submission handling - Send to WhatsApp (+255695571796)
        const contactForm = document.getElementById('contactForm');
        if (contactForm) {
            contactForm.addEventListener('submit', (e) => {
                e.preventDefault();
                
                // Get form values
                const name = document.getElementById('name').value.trim();
                const email = document.getElementById('email').value.trim();
                const phone = document.getElementById('phone').value.trim();
                const project = document.getElementById('project').value;
                const message = document.getElementById('message').value.trim();
                
                // Get project type text
                const projectSelect = document.getElementById('project');
                const projectText = projectSelect.options[projectSelect.selectedIndex].text;
                
                // Format WhatsApp message with proper encoding
                const whatsappMessage = `*New Project Inquiry*%0A%0A` +
                                       `*Name:* ${encodeURIComponent(name)}%0A` +
                                       `*Email:* ${encodeURIComponent(email)}%0A` +
                                       `*Phone:* ${encodeURIComponent(phone)}%0A` +
                                       `*Project Type:* ${encodeURIComponent(projectText)}%0A` +
                                       `*Message:*%0A${encodeURIComponent(message)}%0A%0A` +
                                       `Sent from portfolio website`;
                
                // WhatsApp number (Tanzania format: 255695571796)
                const whatsappNumber = '255695571796';
                
                // Create WhatsApp URL
                const whatsappURL = `https://wa.me/${whatsappNumber}?text=${whatsappMessage}`;
                
                // Show loading state
                const submitBtn = contactForm.querySelector('button[type="submit"]');
                const originalText = submitBtn.innerHTML;
                submitBtn.disabled = true;
                submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Opening WhatsApp...';
                
                // Open WhatsApp after short delay
                setTimeout(() => {
                    // Open WhatsApp in new tab
                    window.open(whatsappURL, '_blank');
                    
                    // Reset form and button
                    contactForm.reset();
                    submitBtn.disabled = false;
                    submitBtn.innerHTML = originalText;
                    
                    // Optional: Show confirmation
                    alert('✅ WhatsApp opened! Please review and send your message.');
                }, 800);
            });
        }
        
        // Animation on scroll (simple implementation)
        const animateElements = document.querySelectorAll('.animate');
        
        const observerOptions = {
            threshold: 0.1,
            rootMargin: '0px 0px -50px 0px'
        };
        
        const observer = new IntersectionObserver((entries) => {
            entries.forEach(entry => {
                if (entry.isIntersecting) {
                    entry.target.style.opacity = 1;
                    entry.target.style.transform = 'translateY(0)';
                    observer.unobserve(entry.target);
                }
            });
        }, observerOptions);
        
        animateElements.forEach(el => {
            el.style.opacity = 0;
            el.style.transform = 'translateY(20px)';
            el.style.transition = 'opacity 0.6s ease, transform 0.6s ease';
            observer.observe(el);
        });
        
        // Initialize animations for elements already in view
        document.addEventListener('DOMContentLoaded', () => {
            animateElements.forEach(el => {
                if (isElementInViewport(el)) {
                    el.style.opacity = 1;
                    el.style.transform = 'translateY(0)';
                }
            });
        });
        
        function isElementInViewport(el) {
            const rect = el.getBoundingClientRect();
            return (
                rect.top <= (window.innerHeight || document.documentElement.clientHeight) &&
                rect.bottom >= 0
            );
        }
    </script>
</body>
</html>