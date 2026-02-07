<?php
// Bot configuration
define('BOT_TOKEN', getenv('BOT_TOKEN') ?: 'Place_Your_Token_Here');
define('API_URL', 'https://api.telegram.org/bot' . BOT_TOKEN . '/');
define('USERS_FILE', __DIR__ . '/users.json');
define('ERROR_LOG', __DIR__ . '/error.log');

// Ensure files exist with proper permissions
if (!file_exists(USERS_FILE)) {
    file_put_contents(USERS_FILE, json_encode([]));
    chmod(USERS_FILE, 0664);
}
if (!file_exists(ERROR_LOG)) {
    file_put_contents(ERROR_LOG, '');
    chmod(ERROR_LOG, 0664);
}

// Error logging
function logError($message) {
    $timestamp = date('Y-m-d H:i:s');
    file_put_contents(ERROR_LOG, "[$timestamp] $message\n", FILE_APPEND);
    error_log($message);
}

// Data management
function loadUsers() {
    try {
        if (!file_exists(USERS_FILE)) {
            file_put_contents(USERS_FILE, json_encode([]));
        }
        $data = file_get_contents(USERS_FILE);
        if (empty($data)) {
            return [];
        }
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
            logError("Failed to write to users.json. Check permissions.");
            return false;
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
        
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, API_URL . 'sendMessage');
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $params);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 5);
        
        $response = curl_exec($ch);
        curl_close($ch);
        
        return true;
    } catch (Exception $e) {
        logError("Send message failed: " . $e->getMessage());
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
            $parts = explode(' ', $text);
            $ref = $parts[1] ?? null;
            
            if ($ref && !isset($users[$chat_id]['referred_by'])) {
                foreach ($users as $id => $user) {
                    if (isset($user['ref_code']) && $user['ref_code'] === $ref && $id != $chat_id) {
                        $users[$chat_id]['referred_by'] = $id;
                        $users[$id]['referrals'] = ($users[$id]['referrals'] ?? 0) + 1;
                        $users[$id]['balance'] = ($users[$id]['balance'] ?? 0) + 50; // Referral bonus
                        sendMessage($id, "🎉 New referral! +50 points bonus!");
                        break;
                    }
                }
            }
            
            $ref_code = $users[$chat_id]['ref_code'];
            $msg = "Welcome to Earning Bot!\nEarn points, invite friends, and withdraw your earnings!\nYour referral code: <b>{$ref_code}</b>";
            sendMessage($chat_id, $msg, getMainKeyboard());
        }
        
    } elseif (isset($update['callback_query'])) {
        $chat_id = $update['callback_query']['message']['chat']['id'];
        $data = $update['callback_query']['data'];
        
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
                $time_diff = time() - ($users[$chat_id]['last_earn'] ?? 0);
                if ($time_diff < 60) {
                    $remaining = 60 - $time_diff;
                    $msg = "⏳ Please wait $remaining seconds before earning again!";
                } else {
                    $earn = 10;
                    $users[$chat_id]['balance'] = ($users[$chat_id]['balance'] ?? 0) + $earn;
                    $users[$chat_id]['last_earn'] = time();
                    $balance = $users[$chat_id]['balance'];
                    $msg = "✅ You earned $earn points!\nNew balance: $balance";
                }
                break;
                
            case 'balance':
                $balance = $users[$chat_id]['balance'] ?? 0;
                $referrals = $users[$chat_id]['referrals'] ?? 0;
                $msg = "💳 Your Balance\nPoints: $balance\nReferrals: $referrals";
                break;
                
            case 'leaderboard':
                $leaderboard = [];
                foreach ($users as $id => $user) {
                    if (isset($user['balance'])) {
                        $leaderboard[$id] = $user['balance'];
                    }
                }
                arsort($leaderboard);
                $top = array_slice($leaderboard, 0, 5, true);
                $msg = "🏆 Top Earners\n";
                $i = 1;
                foreach ($top as $id => $bal) {
                    $msg .= "$i. User $id: $bal points\n";
                    $i++;
                }
                if (empty($top)) {
                    $msg = "🏆 No users yet! Be the first!";
                }
                break;
                
            case 'referrals':
                $ref_code = $users[$chat_id]['ref_code'] ?? 'N/A';
                $referrals = $users[$chat_id]['referrals'] ?? 0;
                $bot_username = explode(':', BOT_TOKEN)[0] ?? 'your_bot';
                $msg = "👥 Referral System\nYour code: <b>{$ref_code}</b>\nReferrals: {$referrals}\nInvite link: https://t.me/{$bot_username}?start={$ref_code}\n50 points per referral!";
                break;
                
            case 'withdraw':
                $min = 100;
                $balance = $users[$chat_id]['balance'] ?? 0;
                if ($balance < $min) {
                    $msg = "🏧 Withdrawal\nMinimum: $min points\nYour balance: $balance\nNeed " . ($min - $balance) . " more points!";
                } else {
                    $amount = $balance;
                    $users[$chat_id]['balance'] = 0;
                    $msg = "🏧 Withdrawal of $amount points requested!\nOur team will process it soon.";
                    // Add actual withdrawal processing here
                }
                break;
                
            case 'help':
                $msg = "❓ Help\n💰 Earn: Get 10 points/min\n👥 Refer: 50 points/ref\n🏧 Withdraw: Min 100 points\nUse buttons below to navigate!";
                break;
                
            default:
                $msg = "Unknown command. Please use the buttons below.";
        }
        
        sendMessage($chat_id, $msg, getMainKeyboard());
    }
    
    saveUsers($users);
}

// Webhook setup function
function setWebhook($webhookUrl) {
    try {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, API_URL . 'setWebhook');
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, ['url' => $webhookUrl]);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 5);
        
        $response = curl_exec($ch);
        curl_close($ch);
        
        logError("Webhook set: $webhookUrl - Response: " . $response);
        return true;
    } catch (Exception $e) {
        logError("Webhook setup failed: " . $e->getMessage());
        return false;
    }
}

// Webhook removal function
function deleteWebhook() {
    try {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, API_URL . 'deleteWebhook');
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 5);
        
        $response = curl_exec($ch);
        curl_close($ch);
        
        logError("Webhook deleted - Response: " . $response);
        return true;
    } catch (Exception $e) {
        logError("Webhook deletion failed: " . $e->getMessage());
        return false;
    }
}

// Handle incoming webhook request
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input = file_get_contents('php://input');
    $update = json_decode($input, true);
    
    if ($update) {
        processUpdate($update);
        http_response_code(200);
        echo 'OK';
    } else {
        logError("Invalid update received: " . $input);
        http_response_code(400);
        echo 'Bad Request';
    }
    exit;
}

// Handle GET requests (for webhook setup and health checks)
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $action = $_GET['action'] ?? '';
    
    switch ($action) {
        case 'setwebhook':
            // Get the current URL for webhook
            $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http';
            $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
            $webhookUrl = $protocol . '://' . $host . '/';
            
            if (setWebhook($webhookUrl)) {
                echo "Webhook set successfully to: $webhookUrl";
            } else {
                echo "Failed to set webhook";
            }
            break;
            
        case 'deletewebhook':
            if (deleteWebhook()) {
                echo "Webhook deleted successfully";
            } else {
                echo "Failed to delete webhook";
            }
            break;
            
        case 'info':
            echo "<h1>Telegram Bot</h1>";
            echo "<p>Bot is running on Render.com</p>";
            echo "<p>Use /setwebhook to configure webhook</p>";
            echo "<p>Current time: " . date('Y-m-d H:i:s') . "</p>";
            break;
            
        default:
            // Health check endpoint
            http_response_code(200);
            echo json_encode([
                'status' => 'online',
                'timestamp' => time(),
                'service' => 'Telegram Bot Webhook'
            ]);
    }
    exit;
}

// Default response
http_response_code(404);
echo 'Not Found';
?>