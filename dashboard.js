  const logoutLink = document.getElementById('logout-link');
  const logoutText = document.getElementById('logout-text');
  const spinner = document.getElementById('spinner');

  logoutLink.addEventListener('click', function(e) {
    e.preventDefault();
    logoutText.style.display = 'none';
    spinner.style.display = 'inline';

    // Simulate logout delay
    setTimeout(() => {
      window.location.href = 'logout.php'; // Adjust to your actual logout script
    }, 1500);
  });