<?php
session_start();
if (!isset($_SESSION['Username'])) {
  header("Location: login.php"); // Redirect if not logged in
  exit();
}
$username = $_SESSION['Username'];
?>


<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>La Cala Beach Resort - Dashboard</title>
  <link rel="stylesheet" href="Unisan2.css">
</head>
<body>

  <header>
    <div class="logo">LA CALA</div>
    <nav>
      <ul>
        <li><a href="#">Dashboard</a></li>
        <li><a href="#">My Bookings</a></li>
        <li><a href="#">Accommodations</a></li>
        <li><a href="#">Dining</a></li>
        
      </ul>
    <div class="dropdown">
    <button class="dropbtn">Dropdown 
      <i class="fa fa-caret-down"></i>
    </button>
    <div class="dropdown-content">
      <a href="#">Link 1</a>
      <a href="#">Link 2</a>
      <a href="#">Link 3</a>
    </div>
  </div>



    </nav>
  </header>

  <section class="hero">
    <div class="hero-content">
      <h1>Welcome to Your Beach Escape, <span id="user-name"><?php echo htmlspecialchars($username); ?></span>!</h1>
      <p>Enjoy exclusive access to your bookings, services, and more.</p>
      <a href="#" class="btn">Book Another Stay</a>
    </div>
  </section>

  <script src = "dashboard.js"></script>
</body>
</html>