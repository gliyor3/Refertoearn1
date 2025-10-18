<?php
// Bot configuration
$bot_token = getenv('BOT_TOKEN') ?: 'Place_Your_Token_Here';
define('BOT_TOKEN', $bot_token);
define('API_URL', 'https://api.telegram.org/bot' . BOT_TOKEN . '/');
define('USERS_FILE', 'users.json');
define('ERROR_LOG', 'error.log');

// Set proper permissions for files
if (file_exists(USERS_FILE)) {
    chmod(USERS_FILE, 0644);
}
if (file_exists(ERROR_LOG)) {
    chmod(ERROR_LOG, 0644);
}

// Error logging
function logError($message) {
    $timestamp = date('Y-m-d H:i:s');
    file_put_contents(ERROR_LOG, "[$timestamp] $message\n", FILE_APPEND);
}

// Data management
function loadUsers() {
    try {
        if (!file_exists(USERS_FILE)) {
            file_put_contents(USERS_FILE, json_encode([]));
            chmod(USERS_FILE, 0644);
        }
        $data = file_get_contents(USERS_FILE);
        return json_decode($data, true) ?: [];
    } catch (Exception $e) {
        logError("Load users failed: " . $e->getMessage());
        return [];
    }
}

function saveUsers($users) {
    try {
        $result = file_put_contents(USERS_FILE, json_encode($users, JSON_PRETTY_PRINT));
        if ($result === false) {
            throw new Exception("Failed to write to users file");
        }
        return true;
    } catch (Exception $e) {
        logError("Save users failed: " . $e->getMessage());
        return false;
    }
}

// Message sending with inline keyboard
function sendMessage($chat_id, $text, $keyboard = null) {
    try {
        $params = [
            'chat_id' => $chat_id,
            'text' => $text,
            'parse_mode' => 'HTML'
        ];
        
        if ($keyboard) {
            $params['reply_markup'] = json_encode([
                'inline_keyboard' => $keyboard
            ]);
        }
        
        $url = API_URL . 'sendMessage';
        $options = [
            'http' => [
                'header' => "Content-type: application/x-www-form-urlencoded\r\n",
                'method' => 'POST',
                'content' => http_build_query($params)
            ]
        ];
        $context = stream_context_create($options);
        file_get_contents($url, false, $context);
        return true;
    } catch (Exception $e) {
        logError("Send message failed: " . $e->getMessage());
        return false;
    }
}

// Answer callback query to remove loading state
function answerCallbackQuery($callback_query_id) {
    try {
        $url = API_URL . 'answerCallbackQuery';
        $params = [
            'callback_query_id' => $callback_query_id
        ];
        
        $options = [
            'http' => [
                'header' => "Content-type: application/x-www-form-urlencoded\r\n",
                'method' => 'POST',
                'content' => http_build_query($params)
            ]
        ];
        $context = stream_context_create($options);
        file_get_contents($url, false, $context);
        return true;
    } catch (Exception $e) {
        logError("Answer callback query failed: " . $e->getMessage());
        return false;
    }
}

// Set webhook
function setWebhook($url) {
    try {
        $webhook_url = $url . '/index.php';
        $result = file_get_contents(API_URL . 'setWebhook?url=' . urlencode($webhook_url));
        logError("Webhook set: " . $result);
        return $result;
    } catch (Exception $e) {
        logError("Set webhook failed: " . $e->getMessage());
        return false;
    }
}

// Delete webhook (for debugging)
function deleteWebhook() {
    try {
        $result = file_get_contents(API_URL . 'deleteWebhook');
        logError("Webhook deleted: " . $result);
        return $result;
    } catch (Exception $e) {
        logError("Delete webhook failed: " . $e->getMessage());
        return false;
    }
}

// Get webhook info (for debugging)
function getWebhookInfo() {
    try {
        $result = file_get_contents(API_URL . 'getWebhookInfo');
        return $result;
    } catch (Exception $e) {
        logError("Get webhook info failed: " . $e->getMessage());
        return false;
    }
}

// Main keyboard
function getMainKeyboard() {
    return [
        [['text' => '💰 Earn', 'callback_data' => 'earn'], ['text' => '💳 Balance', 'callback_data' => 'balance']],
        [['text' => '🏆 Leaderboard', 'callback_data' => 'leaderboard'], ['text' => '👥 Referrals', 'callback_data' => 'referrals']],
        [['text' => '🏧 Withdraw', 'callback_data' => 'withdraw'], ['text' => '❓ Help', 'callback_data' => 'help']]
    ];
}

// Process commands and callbacks
function processUpdate($update) {
    $users = loadUsers();
    
    if (isset($update['message'])) {
        $chat_id = $update['message']['chat']['id'];
        $text = trim($update['message']['text'] ?? '');
        
        // Create new user if doesn't exist
        if (!isset($users[$chat_id])) {
            $users[$chat_id] = [
                'balance' => 0,
                'last_earn' => 0,
                'referrals' => 0,
                'ref_code' => substr(md5($chat_id . time()), 0, 8),
                'referred_by' => null
            ];
        }
        
        if (strpos($text, '/start') === 0) {
            $ref = explode(' ', $text)[1] ?? null;
            if ($ref && !$users[$chat_id]['referred_by']) {
                foreach ($users as $id => $user) {
                    if ($user['ref_code'] === $ref && $id != $chat_id) {
                        $users[$chat_id]['referred_by'] = $id;
                        $users[$id]['referrals']++;
                        $users[$id]['balance'] += 50; // Referral bonus
                        sendMessage($id, "🎉 New referral! +50 points bonus!");
                        break;
                    }
                }
            }
            
            $msg = "Welcome to Earning Bot!\nEarn points, invite friends, and withdraw your earnings!\nYour referral code: <b>{$users[$chat_id]['ref_code']}</b>";
            sendMessage($chat_id, $msg, getMainKeyboard());
        }
        
    } elseif (isset($update['callback_query'])) {
        $callback_query = $update['callback_query'];
        $chat_id = $callback_query['message']['chat']['id'];
        $data = $callback_query['data'];
        $callback_query_id = $callback_query['id'];
        
        // Answer callback query to remove loading state
        answerCallbackQuery($callback_query_id);
        
        if (!isset($users[$chat_id])) {
            $users[$chat_id] = [
                'balance' => 0,
                'last_earn' => 0,
                'referrals' => 0,
                'ref_code' => substr(md5($chat_id . time()), 0, 8),
                'referred_by' => null
            ];
        }
        
        switch ($data) {
            case 'earn':
                $time_diff = time() - $users[$chat_id]['last_earn'];
                if ($time_diff < 60) {
                    $remaining = 60 - $time_diff;
                    $msg = "⏳ Please wait $remaining seconds before earning again!";
                } else {
                    $earn = 10;
                    $users[$chat_id]['balance'] += $earn;
                    $users[$chat_id]['last_earn'] = time();
                    $msg = "✅ You earned $earn points!\nNew balance: {$users[$chat_id]['balance']}";
                }
                break;
                
            case 'balance':
                $msg = "💳 Your Balance\nPoints: {$users[$chat_id]['balance']}\nReferrals: {$users[$chat_id]['referrals']}";
                break;
                
            case 'leaderboard':
                $sorted_users = [];
                foreach ($users as $id => $user_data) {
                    $sorted_users[$id] = $user_data['balance'];
                }
                arsort($sorted_users);
                $top = array_slice($sorted_users, 0, 5, true);
                $msg = "🏆 Top Earners\n";
                $i = 1;
                foreach ($top as $id => $bal) {
                    $msg .= "$i. User $id: $bal points\n";
                    $i++;
                }
                break;
                
            case 'referrals':
                $bot_username = explode(':', BOT_TOKEN)[0];
                $msg = "👥 Referral System\nYour code: <b>{$users[$chat_id]['ref_code']}</b>\nReferrals: {$users[$chat_id]['referrals']}\nInvite link: https://t.me/{$bot_username}?start={$users[$chat_id]['ref_code']}\n50 points per referral!";
                break;
                
            case 'withdraw':
                $min = 100;
                if ($users[$chat_id]['balance'] < $min) {
                    $msg = "🏧 Withdrawal\nMinimum: $min points\nYour balance: {$users[$chat_id]['balance']}\nNeed " . ($min - $users[$chat_id]['balance']) . " more points!";
                } else {
                    $amount = $users[$chat_id]['balance'];
                    $users[$chat_id]['balance'] = 0;
                    $msg = "🏧 Withdrawal of $amount points requested!\nOur team will process it soon.";
                }
                break;
                
            case 'help':
                $msg = "❓ Help\n💰 Earn: Get 10 points/min\n👥 Refer: 50 points/ref\n🏧 Withdraw: Min 100 points\nUse buttons below to navigate!";
                break;
                
            default:
                $msg = "Unknown command. Please use the buttons below.";
                break;
        }
        
        sendMessage($chat_id, $msg, getMainKeyboard());
    }
    
    saveUsers($users);
}

// Handle webhook request
function handleWebhook() {
    $input = file_get_contents('php://input');
    $update = json_decode($input, true);
    
    if ($update) {
        processUpdate($update);
    }
    
    // Always return 200 OK to Telegram
    http_response_code(200);
    echo 'OK';
}

// Display HTML page for web requests
function displayInfoPage() {
    $webhook_info = getWebhookInfo();
    $webhook_data = json_decode($webhook_info, true);
    
    echo '<!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Telegram Bot Status</title>
        <style>
            body { font-family: Arial, sans-serif; max-width: 800px; margin: 0 auto; padding: 20px; }
            .container { background: #f5f5f5; padding: 20px; border-radius: 10px; }
            .status { padding: 10px; border-radius: 5px; margin: 10px 0; }
            .success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
            .warning { background: #fff3cd; color: #856404; border: 1px solid #ffeaa7; }
            .error { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
            .button { display: inline-block; padding: 10px 20px; margin: 5px; background: #007bff; color: white; text-decoration: none; border-radius: 5px; }
            .button:hover { background: #0056b3; }
        </style>
    </head>
    <body>
        <div class="container">
            <h1>🤖 Telegram Bot Status</h1>
            
            <div class="status ' . (BOT_TOKEN !== 'Place_Your_Token_Here' ? 'success' : 'error') . '">
                <strong>Bot Token:</strong> ' . (BOT_TOKEN !== 'Place_Your_Token_Here' ? '✅ Configured' : '❌ Not Configured') . '
            </div>';
    
    if ($webhook_data && $webhook_data['ok']) {
        $webhook_url = $webhook_data['result']['url'] ?? 'Not set';
        $has_custom_certificate = $webhook_data['result']['has_custom_certificate'] ? 'Yes' : 'No';
        $pending_update_count = $webhook_data['result']['pending_update_count'] ?? 0;
        $last_error_date = $webhook_data['result']['last_error_date'] ?? 'Never';
        $last_error_message = $webhook_data['result']['last_error_message'] ?? 'None';
        
        echo '<div class="status ' . ($webhook_url !== 'Not set' ? 'success' : 'warning') . '">
                <strong>Webhook URL:</strong> ' . htmlspecialchars($webhook_url) . '
            </div>
            <div class="status">
                <strong>Pending Updates:</strong> ' . $pending_update_count . '
            </div>
            <div class="status">
                <strong>Last Error:</strong> ' . ($last_error_date !== 'Never' ? date('Y-m-d H:i:s', $last_error_date) : 'Never') . ' - ' . $last_error_message . '
            </div>';
    } else {
        echo '<div class="status error">
                <strong>Webhook Info:</strong> Unable to retrieve webhook information
            </div>';
    }
    
    echo '
            <div class="actions">
                <a href="?set_webhook=1" class="button">Set Webhook</a>
                <a href="?delete_webhook=1" class="button">Delete Webhook</a>
                <a href="?check_webhook=1" class="button">Check Webhook</a>
            </div>
            
            <div class="instructions" style="margin-top: 20px; padding: 15px; background: #e9ecef; border-radius: 5px;">
                <h3>📋 Instructions:</h3>
                <ol>
                    <li>Make sure your BOT_TOKEN is set in Render.com environment variables</li>
                    <li>Click "Set Webhook" to configure the webhook with Telegram</li>
                    <li>Start chatting with your bot in Telegram</li>
                    <li>Monitor errors here if the bot is not responding</li>
                </ol>
            </div>
        </div>
    </body>
    </html>';
}

// Route requests
$request_uri = $_SERVER['REQUEST_URI'];
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'POST') {
    // Handle webhook from Telegram
    handleWebhook();
} elseif ($method === 'GET') {
    // Display info page or handle webhook management
    if (isset($_GET['set_webhook'])) {
        $webhook_url = "https://" . $_SERVER['HTTP_HOST'];
        $result = setWebhook($webhook_url);
        echo "<h1>Setting Webhook</h1>";
        echo "<p>Webhook URL: " . htmlspecialchars($webhook_url) . "</p>";
        echo "<p>Result: " . htmlspecialchars($result) . "</p>";
        echo '<a href="/">← Back to Status</a>';
    } elseif (isset($_GET['delete_webhook'])) {
        $result = deleteWebhook();
        echo "<h1>Deleting Webhook</h1>";
        echo "<p>Result: " . htmlspecialchars($result) . "</p>";
        echo '<a href="/">← Back to Status</a>';
    } elseif (isset($_GET['check_webhook'])) {
        $result = getWebhookInfo();
        echo "<h1>Webhook Information</h1>";
        echo "<pre>" . htmlspecialchars(print_r(json_decode($result, true), true)) . "</pre>";
        echo '<a href="/">← Back to Status</a>';
    } else {
        displayInfoPage();
    }
}

// Initialize files on first run
if (!file_exists(USERS_FILE)) {
    file_put_contents(USERS_FILE, json_encode([]));
    chmod(USERS_FILE, 0644);
}

if (!file_exists(ERROR_LOG)) {
    file_put_contents(ERROR_LOG, "");
    chmod(ERROR_LOG, 0644);
}
?>
