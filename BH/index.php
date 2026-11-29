<?php

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Bayanihan Hub is a community volunteer and assistance coordination system that helps organize community support, activities, and attendance.">
    <title>Bayanihan Hub | Connecting Communities</title>
    <link rel="stylesheet" href="Landing_Page/index.css">
</head>

<body>
<div class="page-overlay">

    <!-- HEADER -->
    <header>
        <div class="container navbar">

            <a href="index.php" class="brand" aria-label="Bayanihan Hub Home">
                <img src="Logo.png" alt="Bayanihan Hub Logo">

                <span>
                    <span class="brand-name">Bayanihan Hub</span>
                    <span class="brand-subtitle">Community Volunteer and Assistance Coordination System</span>
                </span>
            </a>

            <button class="menu-toggle"
                    type="button"
                    id="menuToggle"
                    aria-label="Toggle navigation"
                    aria-expanded="false">
                ☰
            </button>

            <div class="nav-content" id="navContent">

                <nav class="nav-links" aria-label="Main navigation">
                    <a href="#about">About</a>
                    <a href="#features">Features</a>
                    <a href="#how-it-works">How It Works</a>
                    <a href="#benefits">Benefits</a>
                    <a href="#contact">Contact</a>
                </nav>

            </div>
        </div>
    </header>

    <main>

        <!-- HERO SECTION -->
        <section class="hero" id="home">
            <div class="container hero-content">

                <div>
                    <span class="hero-tag">
                        Community • Volunteerism • Assistance
                    </span>

                    <h1>
                        Connecting Volunteers,
                        <span>Strengthening Communities.</span>
                    </h1>

                    <p class="hero-description">
                        Bayanihan Hub is a community volunteer and assistance
                        coordination system designed to make it easier for
                        residents to request help, for volunteers to take part
                        in community activities, and for administrators to
                        organize services and community support.
                    </p>

                    <div class="hero-buttons">
                        <a href="Login_Register/login.php" class="btn btn-light">
                            LOGIN TO YOUR ACCOUNT
                        </a>

                        <a href="Login_Register/register.php" class="btn btn-green">
                            CREATE AN ACCOUNT
                        </a>
                    </div>

                    <p class="hero-note">
                        Making assistance easier through organized
                        coordination and communication.
                    </p>
                </div>

                <div class="hero-visual" aria-hidden="true">
                    <div class="visual-circle">
                        <div class="visual-icon">🤝</div>
                    </div>

                    <div class="floating-card float-one">
                        📋 Organized Requests
                        <span>Assistance coordination</span>
                    </div>

                    <div class="floating-card float-two">
                        🤝 Active Volunteers
                        <span>Working together locally</span>
                    </div>
                </div>

            </div>
        </section>

        <!-- ABOUT SECTION -->
        <section class="section section-white" id="about">
            <div class="container about-grid">

                <div class="about-art">
                    <div>
                        <span class="big-icon">🏘️</span>
                        <strong>Stronger Together</strong>
                        <span>One community, helping one another</span>
                    </div>
                </div>

                <div class="about-copy">
                    <span class="section-kicker">About the System</span>

                    <h2>Making Community Support More Organized</h2>

                    <p>
                        Bayanihan Hub provides a centralized platform for
                        coordinating community assistance and volunteer
                        activities. It helps bring residents, volunteers,
                        and administrators together through a more organized
                        process.
                    </p>

                    <p>
                        Its main objective is to support the proper handling
                        of assistance requests, community activities,
                        volunteer assignments, attendance records, and
                        important announcements.
                    </p>

                    <ul class="check-list">
                        <li>Coordinate community assistance requests</li>
                        <li>Organize volunteers and activity assignments</li>
                        <li>Keep attendance and activity records organized</li>
                    </ul>
                </div>

            </div>
        </section>

        <!-- KEY FEATURES -->
        <section class="section section-soft" id="features">
            <div class="container">

                <div class="section-heading">
                    <span class="section-kicker">What the System Offers</span>
                    <h2>Key Features</h2>
                    <p>
                        Useful tools that help the community coordinate
                        requests, activities, attendance, and updates
                        in one system.
                    </p>
                </div>

                <div class="feature-grid">

                    <article class="feature-card">
                        <div class="feature-icon">📝</div>
                        <h3>Assistance Requests</h3>
                        <p>
                            Residents can submit assistance requests and
                            monitor the status of their submitted requests.
                        </p>
                    </article>

                    <article class="feature-card">
                        <div class="feature-icon">👥</div>
                        <h3>Volunteer Management</h3>
                        <p>
                            Administrators can manage resident accounts
                            and volunteer registrations in an organized way.
                        </p>
                    </article>

                    <article class="feature-card">
                        <div class="feature-icon">📅</div>
                        <h3>Activities and Assignments</h3>
                        <p>
                            Community activities and volunteer assignments
                            can be organized so participants know where
                            they are needed.
                        </p>
                    </article>

                    <article class="feature-card">
                        <div class="feature-icon">▦</div>
                        <h3>QR Code Attendance</h3>
                        <p>
                            QR Code Attendance supports a convenient way
                            to record and monitor volunteer participation
                            in activities.
                        </p>
                    </article>

                    <article class="feature-card">
                        <div class="feature-icon">✉️</div>
                        <h3>Email Notifications</h3>
                        <p>
                            Email Notification integration helps communicate
                            announcements and important updates to selected
                            recipients.
                        </p>
                    </article>

                    <article class="feature-card">
                        <div class="feature-icon">📊</div>
                        <h3>Reports and Records</h3>
                        <p>
                            Organized records and reports help administrators
                            review requests, activities, and community
                            participation.
                        </p>
                    </article>

                </div>
            </div>
        </section>

        <!-- HOW IT WORKS -->
        <section class="section section-white" id="how-it-works">
            <div class="container">

                <div class="section-heading">
                    <span class="section-kicker">Simple and Organized</span>
                    <h2>How It Works</h2>
                    <p>
                        Bayanihan Hub provides different tools for residents,
                        volunteers, and administrators based on their roles.
                    </p>
                </div>

                <div class="steps-grid">

                    <article class="step-card">
                        <div class="step-number">1</div>
                        <h3>Residents</h3>
                        <p>
                            Create an account, submit assistance requests,
                            check request updates, and view community
                            activities.
                        </p>
                    </article>

                    <article class="step-card">
                        <div class="step-number">2</div>
                        <h3>Volunteers</h3>
                        <p>
                            View assigned community activities, participate
                            in volunteer work, and record attendance through
                            QR Code Attendance.
                        </p>
                    </article>

                    <article class="step-card">
                        <div class="step-number">3</div>
                        <h3>Administrators</h3>
                        <p>
                            Manage accounts, coordinate assistance requests
                            and activities, monitor attendance, and send
                            notifications.
                        </p>
                    </article>

                </div>
            </div>
        </section>

        <!-- SYSTEM BENEFITS -->
        <section class="section section-soft" id="benefits">
            <div class="container">

                <div class="section-heading">
                    <span class="section-kicker">Why Bayanihan Hub</span>
                    <h2>System Benefits</h2>
                    <p>
                        Designed to support a more connected, responsive,
                        and organized community.
                    </p>
                </div>

                <div class="benefit-grid">

                    <article class="benefit">
                        <div class="benefit-icon">🔗</div>
                        <div>
                            <h3>Improved Coordination</h3>
                            <p>
                                Brings assistance requests, volunteers,
                                and activities together in one platform.
                            </p>
                        </div>
                    </article>

                    <article class="benefit">
                        <div class="benefit-icon">🗂️</div>
                        <div>
                            <h3>Organized Records</h3>
                            <p>
                                Helps keep request details, attendance,
                                and activity information organized.
                            </p>
                        </div>
                    </article>

                    <article class="benefit">
                        <div class="benefit-icon">⚡</div>
                        <div>
                            <h3>Faster Communication</h3>
                            <p>
                                Supports sharing announcements and updates
                                through email notifications.
                            </p>
                        </div>
                    </article>

                    <article class="benefit">
                        <div class="benefit-icon">📱</div>
                        <div>
                            <h3>Convenient Attendance</h3>
                            <p>
                                QR Code Attendance offers a practical way
                                to record participation.
                            </p>
                        </div>
                    </article>

                    <article class="benefit">
                        <div class="benefit-icon">🤲</div>
                        <div>
                            <h3>Community Participation</h3>
                            <p>
                                Encourages residents and volunteers to
                                take part in community initiatives.
                            </p>
                        </div>
                    </article>

                    <article class="benefit">
                        <div class="benefit-icon">📈</div>
                        <div>
                            <h3>Better Monitoring</h3>
                            <p>
                                Helps administrators review activities
                                and monitor community support records.
                            </p>
                        </div>
                    </article>

                </div>
            </div>
        </section>

        <!-- CALL TO ACTION -->
        <section class="cta">
            <div class="container">

                <h2>Be Part of a Community That Helps</h2>

                <p>
                    Join Bayanihan Hub and take part in making community
                    assistance and volunteer coordination more organized.
                </p>

                <div class="hero-buttons" style="justify-content:center;">
                    <a href="Login_Register/login.php" class="btn btn-light">LOGIN</a>
                    <a href="Login_Register/register.php" class="btn btn-green">REGISTER NOW</a>
                </div>

            </div>
        </section>

        <!-- CONTACT INFORMATION -->
        <section class="section section-white" id="contact">
            <div class="container">

                <div class="section-heading">
                    <span class="section-kicker">Get in Touch</span>
                    <h2>Contact Information</h2>
                    <p>
                        For questions or assistance about Bayanihan Hub,
                        please contact the organization or administrator
                        managing the system.
                    </p>
                </div>

                <div class="contact-grid">

                    <div class="contact-item">
                        <span class="contact-icon">🏢</span>
                        <h3>Organization</h3>
                        <p>Community Administration</p>
                    </div>

                    <div class="contact-item">
                        <span class="contact-icon">📍</span>
                        <h3>Office</h3>
                        <p>Contact your local community office</p>
                    </div>

                    <div class="contact-item">
                        <span class="contact-icon">✉️</span>
                        <h3>Email Support</h3>
                        <p>Contact the system administrator</p>
                    </div>

                </div>

                <p class="contact-note">
                    Official contact details may be provided by the
                    organization managing Bayanihan Hub.
                </p>

            </div>
        </section>

    </main>

    <!-- FOOTER -->
    <footer>
        <div class="container">

            <div class="footer-main">

                <div class="footer-brand">
                    <strong>
                        Bayanihan Hub: Community Volunteer and Assistance
                        Coordination System
                    </strong>

                    <p>
                        Connecting Volunteers, Strengthening Communities,
                        Making Assistance Easier.
                    </p>
                </div>

                <nav class="footer-links" aria-label="Footer navigation">
                    <a href="#home">Home</a>
                    <a href="#about">About</a>
                    <a href="#features">Features</a>
                    <a href="#contact">Contact</a>
                    <a href="Login_Register/login.php">Login</a>
                    <a href="Login_Register/register.php">Register</a>
                </nav>

            </div>

            <div class="copyright">
                © <?php echo date('Y'); ?> Bayanihan Hub. All Rights Reserved.
            </div>

        </div>
    </footer>

</div>

<!-- MOBILE NAVIGATION SCRIPT -->
<script src="Landing_Page/index.js"></script>

</body>
</html>