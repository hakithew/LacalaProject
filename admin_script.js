function editUser(id) {
  alert("Edit function not yet implemented. User ID: " + id);
  // Example: window.location.href = 'edit_user.php?id=' + id;
}

function deleteUser(id) {
  if (confirm("Are you sure you want to delete user ID " + id + "?")) {
    window.location.href = "delete_user.php?id=" + id;
  }
}

function approveBooking(id) {
  fetch(`approve_booking.php?id=${id}`)
    .then(() => {
      alert("Booking approved.");
      location.reload(); // refresh the page to update list
    });
}

function rejectBooking(id) {
  if (confirm("Are you sure you want to reject this booking?")) {
    fetch(`reject_booking.php?id=${id}`)
      .then(() => {
        alert("Booking rejected.");
        location.reload();
      });
  }
  function approveBooking(id) {
  fetch(`php/approve_booking.php?id=${id}`)
    .then(() => {
      alert("Booking approved!");
      location.reload(); // Refreshes the page to reflect updated status
    });
}

}
