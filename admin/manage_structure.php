<?php
session_start();

// Legacy TOEFL ITP "Structure" section is not part of IELTS.
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit();
}

http_response_code(403);
header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Section Disabled - IELTS Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
</head>
<body class="bg-light">
    <div class="container py-5">
        <div class="card border-0 shadow-sm rounded-4 mx-auto" style="max-width: 640px;">
            <div class="card-body p-4 text-center">
                <i class="fas fa-ban fa-3x text-danger mb-3"></i>
                <h1 class="h4 fw-bold mb-2">Legacy Structure Section Disabled</h1>
                <p class="text-muted mb-4">
                    The TOEFL ITP "Structure" section is not part of the IELTS exam.
                    IELTS uses Listening, Reading, Writing, and Speaking. Manage those sections instead.
                </p>
                <div class="d-flex justify-content-center gap-2 flex-wrap">
                    <a href="index.php" class="btn btn-primary rounded-pill px-4">
                        <i class="fas fa-tachometer-alt me-2"></i>Back to Dashboard
                    </a>
                    <a href="manage_listening.php" class="btn btn-outline-secondary rounded-pill px-4">
                        <i class="fas fa-headphones me-2"></i>Manage Listening
                    </a>
                    <a href="manage_reading.php" class="btn btn-outline-secondary rounded-pill px-4">
                        <i class="fas fa-book-open me-2"></i>Manage Reading
                    </a>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
<?php
exit();
