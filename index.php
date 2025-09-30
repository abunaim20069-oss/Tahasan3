<?php
ini_set('display_errors', 1);
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/error.log');
error_reporting(E_ALL);

echo "<h2>🚀 Bot Debug Information</h2>";

$BOT_TOKEN = getenv('BOT_TOKEN');
$ADMIN_ID = getenv('ADMIN_ID');

// Check BOT_TOKEN
if (!$BOT_TOKEN) {
    echo "❌ <strong>BOT_TOKEN is NOT set</strong><br>";
    echo "Please go to Render.com → Your Service → Environment → Add BOT_TOKEN<br>";
} else {
    echo "✅ <strong>BOT_TOKEN is set</strong><br>";
    echo "Token preview: " . substr($BOT_TOKEN, 0, 10) . "..." . "<br>";
}

// Check ADMIN_ID
if (!$ADMIN_ID) {
    echo "❌ ADMIN_ID is NOT set<br>";
} else {
    echo "✅ ADMIN_ID is set: $ADMIN_ID<br>";
}

// Check file permissions
$data_file = "bot_data.json";
if (file_exists($data_file)) {
    if (is_writable($data_file)) {
        echo "✅ bot_data.json is writable<br>";
    } else {
        echo "❌ bot_data.json is NOT writable<br>";
        chmod($data_file, 0666);
    }
} else {
    if (touch($data_file) && chmod($data_file, 0666)) {
        echo "✅ Created bot_data.json with write permissions<br>";
    } else {
        echo "❌ Failed to create bot_data.json<br>";
    }
}

// Test basic PHP functions
echo "<br><strong>PHP Environment:</strong><br>";
echo "PHP Version: " . PHP_VERSION . "<br>";
echo "cURL Enabled: " . (function_exists('curl_version') ? '✅ Yes' : '❌ No') . "<br>";
echo "JSON Enabled: " . (function_exists('json_encode') ? '✅ Yes' : '❌ No') . "<br>";

// Test bot connection
if ($BOT_TOKEN) {
    echo "<br><strong>Testing Bot Connection:</strong><br>";
    $url = "https://api.telegram.org/bot{$BOT_TOKEN}/getMe";
    
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    
    $result = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    if ($result) {
        $data = json_decode($result, true);
        if ($data && $data['ok']) {
            echo "✅ Bot connection successful!<br>";
            echo "Bot name: " . $data['result']['first_name'] . "<br>";
            echo "Bot username: @" . $data['result']['username'] . "<br>";
        } else {
            echo "❌ Bot connection failed<br>";
            echo "Error: " . ($data['description'] ?? 'Unknown error') . "<br>";
        }
    } else {
        echo "❌ Failed to connect to Telegram API<br>";
    }
}

echo "<br><strong>Webhook Information:</strong><br>";
echo "Your webhook URL: https://" . $_SERVER['HTTP_HOST'] . "<br>";
echo "<a href='https://" . $_SERVER['HTTP_HOST'] . "?set_webhook=1' target='_blank'>Click here to set webhook</a><br>";

// Set webhook if requested
if (isset($_GET['set_webhook']) && $BOT_TOKEN) {
    echo "<br><strong>Setting Webhook...</strong><br>";
    $webhook_url = 'https://' . $_SERVER['HTTP_HOST'];
    $url = "https://api.telegram.org/bot{$BOT_TOKEN}/setWebhook?url={$webhook_url}";
    
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    $result = curl_exec($ch);
    curl_close($ch);
    
    $data = json_decode($result, true);
    if ($data && $data['ok']) {
        echo "✅ Webhook set successfully!<br>";
    } else {
        echo "❌ Failed to set webhook: " . ($data['description'] ?? 'Unknown error') . "<br>";
    }
}

echo "<br><hr><br>";
echo "<strong>Next Steps:</strong><br>";
echo "1. If BOT_TOKEN is missing, set it in Render.com environment variables<br>";
echo "2. If bot connection fails, check your token is correct<br>";
echo "3. Click the link above to set webhook<br>";
echo "4. Test your bot by sending /start to it<br>";
?>
