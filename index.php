<?php
session_start();

// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1); // Show errors for debugging
ini_set('log_errors', 1);

// Initialize variables
$error = null;
$success = false;
$generated_certificate = null;

// Handle template upload
if (isset($_FILES['template_upload']) && $_FILES['template_upload']['error'] == 0) {
    $upload_dir = 'templates/';
    if (!file_exists($upload_dir)) {
        mkdir($upload_dir, 0777, true);
    }
    
    $allowed = ['image/png', 'image/jpeg', 'image/jpg', 'image/gif'];
    $file_type = $_FILES['template_upload']['type'];
    
    if (in_array($file_type, $allowed)) {
        $file_name = time() . '_' . basename($_FILES['template_upload']['name']);
        $target_path = $upload_dir . $file_name;
        
        if (move_uploaded_file($_FILES['template_upload']['tmp_name'], $target_path)) {
            $_SESSION['uploaded_template'] = $target_path;
            $_SESSION['template_name'] = pathinfo($file_name, PATHINFO_FILENAME);
            header('Location: ' . $_SERVER['PHP_SELF']);
            exit;
        }
    }
}

// Handle font upload
if (isset($_FILES['font_upload']) && $_FILES['font_upload']['error'] == 0) {
    $upload_dir = 'fonts/';
    if (!file_exists($upload_dir)) {
        mkdir($upload_dir, 0777, true);
    }
    
    $allowed_extensions = ['ttf', 'otf'];
    $file_extension = strtolower(pathinfo($_FILES['font_upload']['name'], PATHINFO_EXTENSION));
    
    if (in_array($file_extension, $allowed_extensions)) {
        $file_name = time() . '_' . basename($_FILES['font_upload']['name']);
        $target_path = $upload_dir . $file_name;
        
        if (move_uploaded_file($_FILES['font_upload']['tmp_name'], $target_path)) {
            $_SESSION['uploaded_font'] = $target_path;
            $_SESSION['font_name'] = pathinfo($file_name, PATHINFO_FILENAME);
            $_SESSION['font_upload_success'] = "Font uploaded successfully!";
            header('Location: ' . $_SERVER['PHP_SELF']);
            exit;
        } else {
            $_SESSION['font_upload_error'] = "Failed to upload font file!";
        }
    } else {
        $_SESSION['font_upload_error'] = "Invalid font file! Only TTF and OTF files are allowed.";
    }
}

// Display upload messages
$upload_success = isset($_SESSION['font_upload_success']) ? $_SESSION['font_upload_success'] : null;
$upload_error = isset($_SESSION['font_upload_error']) ? $_SESSION['font_upload_error'] : null;
unset($_SESSION['font_upload_success']);
unset($_SESSION['font_upload_error']);

// Get available templates
$templates = [];
$templates_dir = 'templates/';
if (file_exists($templates_dir)) {
    $files = scandir($templates_dir);
    foreach ($files as $file) {
        if ($file != '.' && $file != '..' && in_array(strtolower(pathinfo($file, PATHINFO_EXTENSION)), ['png', 'jpg', 'jpeg', 'gif'])) {
            $templates[] = $templates_dir . $file;
        }
    }
}
// Sort templates (newest first)
rsort($templates);
// Add default template at the end
$templates[] = 'certi.png';

// Handle certificate generation
if (isset($_POST['generate'])) {
    $name = ucwords(trim($_POST['name']));
    $template = isset($_POST['template']) ? $_POST['template'] : 'certi.png';
    $pos_x = isset($_POST['pos_x']) && $_POST['pos_x'] != '' ? (int)$_POST['pos_x'] : null;
    $pos_y = isset($_POST['pos_y']) && $_POST['pos_y'] != '' ? (int)$_POST['pos_y'] : null;
    $font_size = isset($_POST['font_size']) ? (int)$_POST['font_size'] : 60;
    $font_color = isset($_POST['font_color']) ? $_POST['font_color'] : '#000000';
    $font_file = isset($_POST['font_file']) ? $_POST['font_file'] : 'AstroSpace-eZ2Bg.ttf';
    $alignment = isset($_POST['alignment']) ? $_POST['alignment'] : 'center';

    // Check if GD library is available
    if (!extension_loaded('gd')) {
        $error = "GD Library is not enabled on this server! Please contact your hosting provider.";
    } elseif ($name == "") {
        $error = "Please enter a name!";
    } elseif (!file_exists($template)) {
        $error = "Template file not found: " . htmlspecialchars($template) . ". Please check if the file exists on the server.";
    } else {
        $createimage = false;
        $extension = strtolower(pathinfo($template, PATHINFO_EXTENSION));
        $error_msg = '';
        
        // Try to load image with error checking
        try {
            $last_error = error_get_last();
            if ($extension == 'png') {
                $createimage = @imagecreatefrompng($template);
                if (!$createimage) {
                    $error_info = $last_error ? $last_error['message'] : 'Unknown error';
                    $error_msg = "Failed to load PNG template. Error: " . $error_info;
                }
            } elseif (in_array($extension, ['jpg', 'jpeg'])) {
                $createimage = @imagecreatefromjpeg($template);
                if (!$createimage) {
                    $error_info = $last_error ? $last_error['message'] : 'Unknown error';
                    $error_msg = "Failed to load JPEG template. Error: " . $error_info;
                }
            } elseif ($extension == 'gif') {
                $createimage = @imagecreatefromgif($template);
                if (!$createimage) {
                    $error_info = $last_error ? $last_error['message'] : 'Unknown error';
                    $error_msg = "Failed to load GIF template. Error: " . $error_info;
                }
            } else {
                $error_msg = "Unsupported image format: " . $extension;
            }
        } catch (Exception $e) {
            $error_msg = "Exception loading image: " . $e->getMessage();
            $createimage = false;
        }
        
        if ($createimage === false) {
            $error = $error_msg ? $error_msg : "Failed to load template image!";
        } else {
            // Create certificate directory if it doesn't exist
            $cert_dir = 'certificate';
            if (!file_exists($cert_dir)) {
                if (!@mkdir($cert_dir, 0755, true)) {
                    $error = "Failed to create certificate directory. Please check folder permissions.";
                    if (is_resource($createimage)) {
                        imagedestroy($createimage);
                    }
                }
            }
            
            if (!isset($error)) {
                // Check if directory is writable
                if (!is_writable($cert_dir)) {
                    $error = "Certificate directory is not writable. Please set permissions to 755 or 777.";
                    if (is_resource($createimage)) {
                        imagedestroy($createimage);
                    }
                } else {
                    $output = $cert_dir . "/" . preg_replace('/[^a-zA-Z0-9]/', '_', $name) . '_' . time() . ".png";
                    
                    // Parse hex color
                    $color_hex = str_replace('#', '', $font_color);
                    if (strlen($color_hex) == 6) {
                        $r = hexdec(substr($color_hex, 0, 2));
                        $g = hexdec(substr($color_hex, 2, 2));
                        $b = hexdec(substr($color_hex, 4, 2));
                    } else {
                        // Default to black if color is invalid
                        $r = $g = $b = 0;
                    }
                    
                    $text_color = @imagecolorallocate($createimage, $r, $g, $b);
                    if ($text_color === false) {
                        $text_color = imagecolorallocate($createimage, 0, 0, 0); // Fallback to black
                    }
                    
                    $rotation = 0;
                    $base_dir = dirname(__FILE__);
                    
                    // Check if font is in fonts directory first, then root directory
                    $font_path = $base_dir . DIRECTORY_SEPARATOR . "fonts" . DIRECTORY_SEPARATOR . $font_file;
                    if (!file_exists($font_path)) {
                        $font_path = $base_dir . DIRECTORY_SEPARATOR . $font_file;
                    }
                    if (!file_exists($font_path)) {
                        $font_path = $base_dir . DIRECTORY_SEPARATOR . "AstroSpace-eZ2Bg.ttf";
                    }
                    
                    // Final check if font exists
                    if (!file_exists($font_path)) {
                        $error = "Font file not found! Tried: " . htmlspecialchars(basename($font_file)) . ". Please upload a font file.";
                        if (is_resource($createimage)) {
                            imagedestroy($createimage);
                        }
                    } else {
                        $certificate_text = $name;
                        $image_width = imagesx($createimage);
                        $image_height = imagesy($createimage);
                        
                        // Auto-adjust font size if needed
                        if ($pos_x === null || $pos_y === null) {
                            // Use auto-centering (default behavior)
                            $pos_x = $image_width / 2;
                            $pos_y = $image_height * 0.75;
                        }
                        
                        // Adjust font size to fit if too large
                        $max_width = $image_width * 0.8;
                        do {
                            $bbox = @imagettfbbox($font_size, $rotation, $font_path, $certificate_text);
                            if ($bbox === false) {
                                $error = "Failed to calculate text box. Font may be corrupted or incompatible.";
                                break;
                            }
                            $text_width = $bbox[2] - $bbox[0];
                            if ($text_width > $max_width && $font_size > 20) {
                                $font_size -= 2;
                            } else {
                                break;
                            }
                        } while (true);

                        if (!isset($error)) {
                            // Calculate position based on alignment
                            $bbox = imagettfbbox($font_size, $rotation, $font_path, $certificate_text);
                            if ($bbox !== false) {
                                $text_width = $bbox[2] - $bbox[0];
                                $text_height = $bbox[1] - $bbox[7];
                                
                                if ($alignment == 'center') {
                                    $origin_x = $pos_x - ($text_width / 2);
                                } elseif ($alignment == 'right') {
                                    $origin_x = $pos_x - $text_width;
                                } else {
                                    $origin_x = $pos_x;
                                }
                                
                                $origin_y = $pos_y;
                                
                                // Add text to image
                                $text_result = @imagettftext($createimage, $font_size, $rotation, $origin_x, $origin_y, $text_color, $font_path, $certificate_text);
                                if ($text_result === false) {
                                    $error = "Failed to add text to image. Please check font file and try again.";
                                } else {
                                    // Save image
                                    $save_result = @imagepng($createimage, $output, 3);
                                    if ($save_result === false) {
                                        $error = "Failed to save certificate! Output path: " . htmlspecialchars($output) . ". Please check directory permissions.";
                                    } else {
                                        // Verify file was created
                                        if (file_exists($output)) {
                                            $success = true;
                                            $generated_certificate = $output;
                                        } else {
                                            $error = "Certificate file was not created. Please check server permissions.";
                                        }
                                    }
                                }
                            } else {
                                $error = "Failed to calculate text dimensions.";
                            }
                        }
                        
                        // Only destroy image if it's still valid
                        if (isset($createimage) && is_resource($createimage)) {
                            imagedestroy($createimage);
                        }
                    }
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <link rel="icon" href="https://bif.org.bd/wp-content/uploads/2020/04/BIF-Logo-02-300x167-1.png" type="image/x-icon">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="assets/css/style.css">
    <title>Advanced Certificate Generator</title>
</head>
<body>
    <div class="container-fluid">
        <div class="row">
            <div class="col-12">
                <div class="header-section">
                    <h1><i class="fas fa-certificate"></i> Advanced Certificate Generator</h1>
                    <p class="subtitle">Create dynamic certificates with custom templates</p>
                </div>
            </div>
        </div>

        <?php if (isset($error)): ?>
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($error); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <?php if (isset($upload_success)): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($upload_success); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <?php if (isset($upload_error)): ?>
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($upload_error); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <?php 
        // Show server diagnostics if there's an error (helpful for debugging)
        if (isset($error) && isset($_POST['generate'])): 
        ?>
            <div class="alert alert-info alert-dismissible fade show" role="alert">
                <strong><i class="fas fa-info-circle"></i> Server Diagnostics:</strong><br>
                <small>
                    GD Library: <?php echo extension_loaded('gd') ? '<span class="text-success">✓ Enabled</span>' : '<span class="text-danger">✗ Not Available</span>'; ?><br>
                    PHP Version: <?php echo phpversion(); ?><br>
                    Certificate Directory: <?php echo file_exists('certificate') ? '<span class="text-success">✓ Exists</span>' : '<span class="text-danger">✗ Missing</span>'; ?>
                    <?php if (file_exists('certificate')): ?>
                        | Writable: <?php echo is_writable('certificate') ? '<span class="text-success">✓ Yes</span>' : '<span class="text-danger">✗ No</span>'; ?>
                    <?php endif; ?><br>
                    Template File: <?php 
                        $template_check = isset($template) ? $template : (isset($_POST['template']) ? $_POST['template'] : 'certi.png');
                        echo file_exists($template_check) ? '<span class="text-success">✓ ' . htmlspecialchars($template_check) . '</span>' : '<span class="text-danger">✗ ' . htmlspecialchars($template_check) . ' Not Found</span>'; 
                    ?><br>
                    Font Check: <?php 
                        if (isset($font_file)) {
                            $font_path_check = dirname(__FILE__) . "/fonts/" . $font_file;
                            if (!file_exists($font_path_check)) {
                                $font_path_check = dirname(__FILE__) . "/" . $font_file;
                            }
                            if (!file_exists($font_path_check)) {
                                $font_path_check = dirname(__FILE__) . "/AstroSpace-eZ2Bg.ttf";
                            }
                            echo file_exists($font_path_check) ? '<span class="text-success">✓ ' . htmlspecialchars(basename($font_path_check)) . '</span>' : '<span class="text-danger">✗ Font Not Found</span>';
                        }
                    ?>
                </small>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <?php if (isset($success) && isset($generated_certificate)): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <i class="fas fa-check-circle"></i> Certificate generated successfully!
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
            <div class="row mb-4">
                <div class="col-12 text-center">
                    <img src="<?php echo htmlspecialchars($generated_certificate); ?>" class="generated-certificate" alt="Generated Certificate">
                    <br><br>
                    <a href="<?php echo htmlspecialchars($generated_certificate); ?>" class="btn btn-success btn-lg" download>
                        <i class="fas fa-download"></i> Download Certificate
                    </a>
                </div>
            </div>
        <?php endif; ?>

        <div class="row">
            <!-- Left Panel - Template Selection & Upload -->
            <div class="col-lg-4">
                <div class="card mb-4">
                    <div class="card-header">
                        <h5><i class="fas fa-image"></i> Certificate Template</h5>
                    </div>
                    <div class="card-body">
                        <div class="mb-3">
                            <label class="form-label">Upload New Template</label>
                            <form method="post" enctype="multipart/form-data" class="mb-3">
                                <div class="input-group">
                                    <input type="file" name="template_upload" class="form-control" accept="image/png,image/jpeg,image/jpg,image/gif" id="templateUpload" required>
                                    <button type="submit" class="btn btn-primary">
                                        <i class="fas fa-upload"></i> Upload
                                    </button>
                                </div>
                                <small class="text-muted">Supports PNG, JPG, JPEG, GIF</small>
                            </form>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Select Template</label>
                            <select class="form-select" id="templateSelect" name="template">
                                <?php foreach ($templates as $tmpl): ?>
                                    <option value="<?php echo htmlspecialchars($tmpl); ?>" <?php echo (isset($_POST['template']) && $_POST['template'] == $tmpl) ? 'selected' : (($tmpl == 'certi.png') ? 'selected' : ''); ?>>
                                        <?php echo htmlspecialchars(basename($tmpl)); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div id="templatePreview" class="template-preview">
                            <img id="previewImage" src="<?php echo htmlspecialchars(isset($_POST['template']) ? $_POST['template'] : 'certi.png'); ?>" alt="Template Preview">
                        </div>
                    </div>
                </div>
            </div>

            <!-- Middle Panel - Configuration -->
            <div class="col-lg-4">
                <div class="card mb-4">
                    <div class="card-header">
                        <h5><i class="fas fa-cog"></i> Configuration</h5>
                    </div>
                    <div class="card-body">
                        <form method="post" id="certificateForm">
                            <input type="hidden" name="template" id="templateInput" value="<?php echo htmlspecialchars(isset($_POST['template']) ? $_POST['template'] : 'certi.png'); ?>">
                            
                            <div class="mb-3">
                                <label class="form-label">Name</label>
                                <input type="text" name="name" class="form-control" id="nameInput" 
                                       placeholder="Enter Name Here..." 
                                       value="<?php echo isset($_POST['name']) ? htmlspecialchars($_POST['name']) : ''; ?>" required>
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Font File</label>
                                
                                <select class="form-select" name="font_file" id="fontSelect">
                                    <?php
                                    $font_files = [];
                                    
                                    // Get fonts from fonts directory
                                    $fonts_dir = 'fonts/';
                                    if (file_exists($fonts_dir)) {
                                        $uploaded_fonts = glob($fonts_dir . '*.ttf');
                                        $uploaded_fonts = array_merge($uploaded_fonts, glob($fonts_dir . '*.otf'));
                                        foreach ($uploaded_fonts as $font) {
                                            $font_files[] = ['path' => $font, 'name' => basename($font), 'uploaded' => true];
                                        }
                                    }
                                    
                                    // Get fonts from root directory
                                    $root_fonts = glob('*.ttf');
                                    $root_fonts = array_merge($root_fonts, glob('*.otf'));
                                    foreach ($root_fonts as $font) {
                                        $font_files[] = ['path' => $font, 'name' => basename($font), 'uploaded' => false];
                                    }
                                    
                                    // Sort: uploaded fonts first, then root fonts
                                    usort($font_files, function($a, $b) {
                                        if ($a['uploaded'] == $b['uploaded']) {
                                            return strcmp($a['name'], $b['name']);
                                        }
                                        return $b['uploaded'] - $a['uploaded'];
                                    });
                                    
                                    foreach ($font_files as $font):
                                        $display_name = $font['name'];
                                        if ($font['uploaded']) {
                                            $display_name .= ' (Uploaded)';
                                        }
                                        $font_value = $font['uploaded'] ? basename($font['path']) : $font['name'];
                                    ?>
                                        <option value="<?php echo htmlspecialchars($font_value); ?>" 
                                                <?php echo (isset($_POST['font_file']) && $_POST['font_file'] == $font_value) ? 'selected' : (($font_value == 'AstroSpace-eZ2Bg.ttf' && !isset($_POST['font_file'])) ? 'selected' : ''); ?>>
                                            <?php echo htmlspecialchars($display_name); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Font Size</label>
                                    <input type="number" name="font_size" class="form-control" id="fontSize" 
                                           value="<?php echo isset($_POST['font_size']) ? (int)$_POST['font_size'] : 60; ?>" 
                                           min="20" max="200" required>
                                </div>

                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Font Color</label>
                                    <input type="color" name="font_color" class="form-control form-control-color" id="fontColor" 
                                           value="<?php echo isset($_POST['font_color']) ? htmlspecialchars($_POST['font_color']) : '#000000'; ?>">
                                </div>
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Text Alignment</label>
                                <select class="form-select" name="alignment" id="alignmentSelect">
                                    <option value="left" <?php echo (isset($_POST['alignment']) && $_POST['alignment'] == 'left') ? 'selected' : ''; ?>>Left</option>
                                    <option value="center" <?php echo (isset($_POST['alignment']) && $_POST['alignment'] == 'center' || !isset($_POST['alignment'])) ? 'selected' : ''; ?>>Center</option>
                                    <option value="right" <?php echo (isset($_POST['alignment']) && $_POST['alignment'] == 'right') ? 'selected' : ''; ?>>Right</option>
                                </select>
                            </div>

                            <div class="mb-3">
                                <label class="form-label">
                                    Position (Click on preview to set)
                                    <button type="button" class="btn btn-sm btn-outline-secondary ms-2" id="enablePositioning">
                                        <i class="fas fa-crosshairs"></i> Enable Positioning
                                    </button>
                                </label>
                                <div class="row">
                                    <div class="col-6">
                                        <input type="number" name="pos_x" class="form-control" id="posX" 
                                               placeholder="X Position" 
                                               value="<?php echo isset($_POST['pos_x']) ? (int)$_POST['pos_x'] : ''; ?>">
                                    </div>
                                    <div class="col-6">
                                        <input type="number" name="pos_y" class="form-control" id="posY" 
                                               placeholder="Y Position" 
                                               value="<?php echo isset($_POST['pos_y']) ? (int)$_POST['pos_y'] : ''; ?>">
                                    </div>
                                </div>
                                <small class="text-muted">Leave empty for auto-centering</small>
                            </div>

                            <button type="submit" name="generate" class="btn btn-primary btn-lg w-100">
                                <i class="fas fa-magic"></i> Generate Certificate
                            </button>
                        </form>
                    </div>
                </div>
            </div>

            <!-- Right Panel - Live Preview -->
            <div class="col-lg-4">
                <div class="card mb-4">
                    <div class="card-header">
                        <h5><i class="fas fa-eye"></i> Live Preview</h5>
                    </div>
                    <div class="card-body">
                        <div id="livePreview" class="live-preview">
                            <canvas id="previewCanvas"></canvas>
                            <div id="previewOverlay" class="preview-overlay">
                                <div id="namePreview" class="name-preview"></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <footer class="text-center py-4">
        <p>Developed by <a target="_blank" href="https://esoft.com.bd" class="text-decoration-none">e-Soft</a></p>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="assets/js/script.js"></script>
  </body>
</html>
