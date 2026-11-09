
<?php
require_once "config.php";

$institutionName = get_system_setting(
    $pdo,
    "institution_name",
    "CampusHub"
);

$academicYear = get_system_setting(
    $pdo,
    "academic_year",
    "2026/2027"
);

$currentSemester = get_system_setting(
    $pdo,
    "current_semester",
    "Semester 1"
);
$contactEmail = get_system_setting(
    $pdo,
    "contact_email",
    ""
);

$contactPhone = get_system_setting(
    $pdo,
    "contact_phone",
    ""
);

$institutionAddress = get_system_setting(
    $pdo,
    "institution_address",
    ""
);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

   <title><?php echo e($institutionName); ?> | Smart Campus Management</title>

    <meta name="description"
          content="CampusHub is a modern campus management system for students, staff, courses and attendance.">

    <link rel="stylesheet" href="style.css">
</head>

<body>

   
    <!-- NAVIGATION -->
<header class="header">
    <div class="container navbar">

        <a href="index.php" class="logo">
            <span class="logo-icon">C</span>
            <span>Campus<span class="logo-highlight">Hub</span></span>
        </a>

        <nav class="nav-links">
            <a href="#home">Home</a>
            <a href="#features">Features</a>
            <a href="#about">About</a>
            <a href="#contact">Contact</a>
        </nav>

        <div class="login-actions">

            <a href="admin_login.php" class="login-button">
                Admin Login
            </a>

            <a href="student_login.php" class="login-button">
                Student Login
            </a>

            <a href="staff_login.php" class="login-button">
                Staff Login
            </a>

        </div>

    </div>
</header>


    <!-- HERO SECTION -->
    <main>

        <section class="hero" id="home">
            <div class="container hero-grid">

                <div class="hero-content">

                    <div class="hero-label">
                        <span class="online-dot"></span>
                        SMART CAMPUS PLATFORM
                    </div>
					<div class="academic-info">

</div>

                   <h1>
    Manage Your Campus
    <span>Smarter and Faster.</span>
</h1>

                    <p>
                        CampusHub brings students, staff, courses,
                        attendance and academic activities together
                        in one modern management platform.
                    </p>
					<div class="academic-info">

    <div class="academic-item">
        <span>Academic Year</span>
        <strong>
            <?php echo e($academicYear); ?>
        </strong>
    </div>

    <div class="academic-item">
        <span>Current Semester</span>
        <strong>
            <?php echo e($currentSemester); ?>
        </strong>
    </div>

</div>

                    <div class="hero-buttons">
                        <a href="#features" class="primary-button">
                            Explore Features →
                        </a>

                        <a href="#about" class="secondary-button">
                            Learn More
                        </a>
                    </div>

                    <div class="hero-note">
                        <span>✓</span>
                        Simple · Secure · Efficient
                    </div>

                </div>


                <div class="hero-visual">

                    <div class="visual-top">
                        <span class="visual-dot"></span>
                        <span class="visual-dot"></span>
                        <span class="visual-dot"></span>
                        <span class="visual-title">
                            CampusHub Dashboard
                        </span>
                    </div>

                    <div class="visual-content">

                        <div class="visual-heading">
                            <div>
                                <small>WELCOME TO</small>
                                <h3>Campus Overview</h3>
                            </div>

                            <div class="visual-avatar">CH</div>
                        </div>

                        <div class="visual-cards">

                            <div class="visual-card">
                                <span>👨‍🎓</span>
                                <small>Students</small>
                                <strong>Manage</strong>
                            </div>

                            <div class="visual-card">
                                <span>👩‍🏫</span>
                                <small>Staff</small>
                                <strong>Manage</strong>
                            </div>

                            <div class="visual-card">
                                <span>📚</span>
                                <small>Courses</small>
                                <strong>Manage</strong>
                            </div>

                            <div class="visual-card">
                                <span>📊</span>
                                <small>Reports</small>
                                <strong>View</strong>
                            </div>

                        </div>

                        <div class="visual-progress">
                            <div class="progress-heading">
                                <span>Academic Management</span>
                                <span>Organized</span>
                            </div>

                            <div class="progress-line">
                                <div class="progress-value"></div>
                            </div>
                        </div>

                    </div>

                </div>

            </div>
        </section>


        <!-- INTRODUCTION -->
        <section class="intro-section" id="about">
            <div class="container intro-content">

                <div class="section-label">ABOUT CAMPUSHUB</div>

                <h2>
                    One Platform.
                    <span>Complete Campus Management.</span>
                </h2>

                <p>
                    CampusHub is designed to make academic
                    administration easier. It helps institutions
                    organize important campus information and
                    manage daily activities efficiently.
                </p>

            </div>
        </section>


        <!-- FEATURES -->
        <section class="features-section" id="features">

            <div class="container">

                <div class="section-heading">
                    <div class="section-label">
                        OUR SYSTEM MODULES
                    </div>

                    <h2>Everything Your Campus Needs</h2>

                    <p>
                        Explore the main modules of the CampusHub
                        management platform.
                    </p>
                </div>


                <div class="features-grid">

                    <article class="feature-card">
                        <div class="feature-icon blue">🎓</div>

                        <h3>Student Management</h3>

                        <p>
                            Register students, update profiles
                            and organize student records.
                        </p>
                    </article>


                    <article class="feature-card">
                        <div class="feature-icon purple">👨‍🏫</div>

                        <h3>Staff Management</h3>

                        <p>
                            Organize staff information,
                            departments and responsibilities.
                        </p>
                    </article>


                    <article class="feature-card">
                        <div class="feature-icon green">📅</div>

                        <h3>Attendance Management</h3>

                        <p>
                            Record and monitor attendance
                            for students and staff.
                        </p>
                    </article>


                    <article class="feature-card">
                        <div class="feature-icon orange">📖</div>

                        <h3>Course Management</h3>

                        <p>
                            Organize courses, departments
                            and academic information.
                        </p>
                    </article>


                    <article class="feature-card">
                        <div class="feature-icon pink">📚</div>

                        <h3>Library Management</h3>

                        <p>
                            Manage books, borrowing,
                            returns and library members.
                        </p>
                    </article>


                    <article class="feature-card">
                        <div class="feature-icon cyan">📊</div>

                        <h3>Reports & Analytics</h3>

                        <p>
                            View organized reports and
                            understand campus activities.
                        </p>
                    </article>

                </div>

            </div>
        </section>


        <!-- CALL TO ACTION -->
        <section class="cta-section">
            <div class="container">

                <div class="cta-box">

                    <div>
                        <div class="section-label">
                            CAMPUS ADMINISTRATION
                        </div>

                        <h2>Ready to Manage Your Campus?</h2>

                        <p>
                            Access the administration area
                            to manage your campus information.
                        </p>
                    </div>

                    <a href="admin_login.php" class="primary-button">
                        Access Admin Panel →
                    </a>

                </div>

            </div>
        </section>

    </main>


   <!-- FOOTER -->
<footer class="footer" id="contact">

    <div class="container footer-content">

        <a href="index.php" class="logo">
            <span class="logo-icon">C</span>
            <span><?php echo e($institutionName); ?></span>
        </a>

        <p>
            © <?php echo date("Y"); ?>
            <?php echo e($institutionName); ?>.
            Smart Campus Management System.
        </p>

        <div class="footer-contact">

            <h3>Contact Information</h3>

            <?php if ($contactEmail !== ""): ?>
                <p>
                    Email: <?php echo e($contactEmail); ?>
                </p>
            <?php endif; ?>

            <?php if ($contactPhone !== ""): ?>
                <p>
                    Phone: <?php echo e($contactPhone); ?>
                </p>
            <?php endif; ?>

            <?php if ($institutionAddress !== ""): ?>
                <p>
                    Address: <?php echo e($institutionAddress); ?>
                </p>
            <?php endif; ?>

        </div>

        <a href="#home">Back to Top ↑</a>

    </div>

</footer>

</body>
</html>