<?php

function processFileUpload($file, $uploadDir) {
    // 3MB Limit (3 * 1024 * 1024 bytes)
    $maxSize = 3 * 1024 * 1024; 
    
    if ($file['size'] > $maxSize) {
        return ['success' => false, 'error' => 'File size exceeds 3MB limit.'];
    }

    if (!file_exists($uploadDir)) {
        if (!mkdir($uploadDir, 0777, true)) {
            return ['success' => false, 'error' => 'Failed to create upload directory.'];
        }
    }

    $fileName = time() . "_" . basename($file['name']);
    $targetFile = $uploadDir . $fileName;
    $fileType = strtolower(pathinfo($targetFile, PATHINFO_EXTENSION));

    $allowedTypes = ['jpg', 'jpeg', 'png', 'gif', 'pdf', 'txt'];
    if (!in_array($fileType, $allowedTypes, true)) {
        return ['success' => false, 'error' => 'Invalid file type. Allowed: JPG, PNG, GIF, PDF, TXT.'];
    }

    $validImageTypes = ['jpg', 'jpeg', 'png'];
    
    if (in_array($fileType, $validImageTypes)) {
        $ok = false;
        if (!empty($file['size']) && $file['size'] > 1048576) {
            $ok = compressImage($file['tmp_name'], $targetFile, 75);
        }
        if (!$ok) {
            $ok = move_uploaded_file($file['tmp_name'], $targetFile);
        }
        if (!$ok) {
            $ok = @copy($file['tmp_name'], $targetFile);
        }
        return $ok
            ? ['success' => true, 'filename' => $fileName]
            : ['success' => false, 'error' => 'Failed to upload image.'];
    } else {
        $ok = move_uploaded_file($file['tmp_name'], $targetFile);
        if (!$ok) {
            $ok = @copy($file['tmp_name'], $targetFile);
        }
        return $ok
            ? ['success' => true, 'filename' => $fileName]
            : ['success' => false, 'error' => 'Failed to upload file.'];
    }
}

function compressImage($source, $destination, $quality) {
    $info = getimagesize($source);
    if ($info === false) {
        return false; // Not a valid image
    }
    
    $mime = $info['mime'];
    // Target size: 1MB (1048576 bytes)
    $targetSizeBytes = 1048576;

    switch ($mime) {
        case 'image/jpeg':
            if (!function_exists('imagecreatefromjpeg') || !function_exists('imagejpeg')) {
                return false;
            }
            $image = imagecreatefromjpeg($source);
            if (!$image) return false;
            
            // Resize if width > 1920
            if (function_exists('imagescale') && imagesx($image) > 1920) {
                $image = imagescale($image, 1920);
            }
            
            // Iterative compression to get under 1MB
            $currentQuality = $quality;
            $result = false;
            
            do {
                $result = imagejpeg($image, $destination, $currentQuality);
                if (!$result) break;
                
                clearstatcache();
                $size = filesize($destination);
                
                if ($size > $targetSizeBytes) {
                    $currentQuality -= 10; // Reduce quality
                }
            } while ($size > $targetSizeBytes && $currentQuality >= 10);

            imagedestroy($image);
            return $result;
            
        case 'image/png':
            if (!function_exists('imagecreatefrompng') || !function_exists('imagepng')) {
                return false;
            }
            $image = imagecreatefrompng($source);
            if (!$image) return false;
            
            if (function_exists('imagescale') && imagesx($image) > 1920) {
                $image = imagescale($image, 1920);
            }
            
            if (function_exists('imagealphablending')) {
                imagealphablending($image, false);
            }
            if (function_exists('imagesavealpha')) {
                imagesavealpha($image, true);
            }
            
            // PNG compression level 9 (Max)
            $result = imagepng($image, $destination, 9);
            imagedestroy($image);
            return $result;
            
        default:
            return false;
    }
}
?>
