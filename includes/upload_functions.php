<?php
/** Save an uploaded profile picture. Returns the new file name or throws. */
function save_profile_image(array $file, int $user_id): string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('The upload did not finish. Please try again.');
    }
    if ($file['size'] > 5 * 1024 * 1024) {
        throw new RuntimeException('The picture is too large. The limit is 5 MB.');
    }
    // Decide the type from the file itself, never from the browser or the name.
    $types = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif'];
    $mime  = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    if (!isset($types[$mime]) || !getimagesize($file['tmp_name'])) {
        throw new RuntimeException('Please choose a JPG, PNG or GIF picture.');
    }
    $name = "user_{$user_id}_" . bin2hex(random_bytes(8)) . '.' . $types[$mime];
    if (!move_uploaded_file($file['tmp_name'], APP_ROOT . '/assets/images/profiles/' . $name)) {
        throw new RuntimeException('The picture could not be saved. Please try again.');
    }
    return $name;
}
