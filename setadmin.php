<?php
require_once 'db.php';

// Set new password
$newPassword = 'newadminpassword'; // Change this to your desired password
$hash = password_hash($newPassword, PASSWORD_DEFAULT);

// Update admin user (adjust email/role as needed)
$sql = "UPDATE users SET password = '$hash' WHERE email = 'admin@foodie.com' AND role = 'admin'";
if (mysqli_query($conn, $sql)) {
    echo "Admin password updated successfully! New password: $newPassword";
} else {
    echo "Error updating password: " . mysqli_error($conn);
}
?>