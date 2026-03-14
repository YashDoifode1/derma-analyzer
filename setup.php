<?php
// setup.php - Run this once to set up directories
echo "<h2>Setting up Derma Analyzer on InfinityFree</h2>";

$directories = [
    __DIR__ . '/uploads',
    __DIR__ . '/temp',
    __DIR__ . '/logs',
    __DIR__ . '/config'
];

foreach ($directories as $dir) {
    echo "Checking: $dir ... ";
    if (!file_exists($dir)) {
        if (mkdir($dir, 0755, true)) {
            echo "Created<br>";
        } else {
            echo "Failed to create!<br>";
        }
    } else {
        echo "Exists<br>";
    }
    
    // Check write permissions
    if (is_writable($dir)) {
        echo "&nbsp;&nbsp;✓ Writable<br>";
    } else {
        echo "&nbsp;&nbsp;✗ Not writable - please check permissions<br>";
        // Try to fix permissions
        chmod($dir, 0755);
    }
}

// Test file writing
echo "<h3>Testing file writing:</h3>";
$test_file = __DIR__ . '/temp/test.txt';
if (file_put_contents($test_file, 'test')) {
    echo "✓ Can write to temp directory<br>";
    unlink($test_file);
} else {
    echo "✗ Cannot write to temp directory<br>";
}

echo "<h3>Next Steps:</h3>";
echo "1. Update database credentials in config/database.php<br>";
echo "2. Make sure your ngrok URL is correct and running<br>";
echo "3. Check php_errors.log in the logs directory for any issues<br>";
?>