<?php
// Set error logging
ini_set('display_errors', 0);
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/error.log');

// Get environment variables
$BOT_TOKEN = getenv('BOT_TOKEN');
$ADMIN_ID = getenv('ADMIN_ID') ?: 5830499612;
$DATA_FILE = "bot_data.json";

// Check if bot token is set
if (!$BOT_TOKEN) {
    error_log("BOT_TOKEN environment variable is not set!");
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        echo "Bot token not configured. Please set BOT_TOKEN environment variable.";
        exit;
    }
    http_response_code(500);
    exit;
}

// Telegram Bot API function
function botSendRequest($method, $params = []) {
    global $BOT_TOKEN;
    $url = "https://api.telegram.org/bot{$BOT_TOKEN}/{$method}";
    
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $params);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    
    $result = curl_exec($ch);
    curl_close($ch);
    
    return json_decode($result, true);
}

function sendMessage($chat_id, $text, $reply_markup = null, $parse_mode = null) {
    $params = [
        'chat_id' => $chat_id,
        'text' => $text
    ];
    
    if ($reply_markup) $params['reply_markup'] = json_encode($reply_markup);
    if ($parse_mode) $params['parse_mode'] = $parse_mode;
    
    return botSendRequest('sendMessage', $params);
}

function editMessageText($chat_id, $message_id, $text, $reply_markup = null, $parse_mode = null) {
    $params = [
        'chat_id' => $chat_id,
        'message_id' => $message_id,
        'text' => $text
    ];
    
    if ($reply_markup) $params['reply_markup'] = json_encode($reply_markup);
    if ($parse_mode) $params['parse_mode'] = $parse_mode;
    
    return botSendRequest('editMessageText', $params);
}

function answerCallbackQuery($callback_query_id, $text = null, $show_alert = false) {
    $params = [
        'callback_query_id' => $callback_query_id
    ];
    
    if ($text) $params['text'] = $text;
    if ($show_alert) $params['show_alert'] = $show_alert;
    
    return botSendRequest('answerCallbackQuery', $params);
}

function deleteMessage($chat_id, $message_id) {
    $params = [
        'chat_id' => $chat_id,
        'message_id' => $message_id
    ];
    
    return botSendRequest('deleteMessage', $params);
}

// ========== DATA ==========
function load_data() {
    global $DATA_FILE;
    try {
        if (file_exists($DATA_FILE)) {
            $content = file_get_contents($DATA_FILE);
            $data = json_decode($content, true);
            if ($data === null) {
                error_log("Invalid JSON in data file, initializing empty data");
                $data = [];
            }
        } else {
            $data = [];
        }
    } catch (Exception $e) {
        error_log("Error loading data: " . $e->getMessage());
        $data = [];
    }
    
    $data["products"] = $data["products"] ?? [];
    $data["balances"] = $data["balances"] ?? [];
    $data["pending_payments"] = $data["pending_payments"] ?? [];
    $data["unmatched_payments"] = $data["unmatched_payments"] ?? [];
    $data["orders"] = $data["orders"] ?? [];
    $data["total_sales"] = $data["total_sales"] ?? 0.0;
    return $data;
}

function save_data($d) {
    global $DATA_FILE;
    try {
        file_put_contents($DATA_FILE, json_encode($d, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        return true;
    } catch (Exception $e) {
        error_log("Error saving data: " . $e->getMessage());
        return false;
    }
}

// Initialize data
$data = load_data();
$products = &$data["products"];
$balances = &$data["balances"];
$pending_payments = &$data["pending_payments"];
$unmatched_payments = &$data["unmatched_payments"];
$orders = &$data["orders"];
$total_sales = &$data["total_sales"];

// VPN prices configuration
$vpn_prices = [
    "Express VPN" => ["price" => 30, "days" => 7],
    "Nord VPN" => ["price" => 40, "days" => 7],
    "PIA VPN" => ["price" => 30, "days" => 7],
    "Surfshark" => ["price" => 30, "days" => 7],
    "HotspotShield VPN" => ["price" => 30, "days" => 7],
    "HMA VPN" => ["price" => 30, "days" => 7],
    "IPVanish VPN" => ["price" => 30, "days" => 7],
    "Cyberghost VPN" => ["price" => 15, "days" => 3],
    "Vypr VPN" => ["price" => 15, "days" => 3],
    "X VPN" => ["price" => 30, "days" => 7],
    "Pure VPN" => ["price" => 30, "days" => 7],
    "Panda VPN" => ["price" => 15, "days" => 3],
    "Turbo VPN" => ["price" => 30, "days" => 7],
    "Sky VPN" => ["price" => 30, "days" => 7],
    "Potato VPN" => ["price" => 30, "days" => 7],
    "Zoog VPN" => ["price" => 15, "days" => 3],
    "Bitdefender VPN" => ["price" => 30, "days" => 7]
];

$product_fields = [
    "Express VPN" => ["Gmail", "Password", "PC Key"],
    "HMA VPN" => ["Activation Key"],
];

$PAYMENT_NUMBER = "+8801813975847";

// Helper functions
function main_menu_markup() {
    return [
        'keyboard' => [
            ["🛒 Buy Products", "💰 Add Balance"],
            ["📦 My Orders", "💳 Balance"]
        ],
        'resize_keyboard' => true
    ];
}

function admin_menu_markup() {
    return [
        'keyboard' => [
            ["📊 Total Sales", "📈 Current Stock"],
            ["➕ Add VPN Account", "⬅️ Main Menu (User)"]
        ],
        'resize_keyboard' => true
    ];
}

function norm_text($s) {
    return is_string($s) ? strtolower(trim(preg_replace('/\s+/', ' ', $s))) : "";
}

function ensure_user($uid) {
    global $balances, $orders;
    if (!isset($balances[$uid])) $balances[$uid] = 0.0;
    if (!isset($orders[$uid])) $orders[$uid] = [];
}

function parse_trx_id($text) {
    if (preg_match('/TrxID[:\s]+([A-Za-z0-9]+)/i', $text, $matches)) {
        return strtolower($matches[1]);
    }
    if (preg_match('/TxnID[:\s]+([A-Za-z0-9]+)/i', $text, $matches)) {
        return strtolower($matches[1]);
    }
    return null;
}

function parse_amount($text) {
    $text = str_replace(",", "", $text);
    if (preg_match('/\bTk\s?([0-9]+(?:\.[0-9]{1,2})?)\b/i', $text, $matches)) {
        return floatval($matches[1]);
    }
    return null;
}

function create_inline_keyboard($buttons) {
    return ['inline_keyboard' => $buttons];
}

function force_reply_markup() {
    return ['force_reply' => true, 'selective' => true];
}

// Webhook handler
$input = json_decode(file_get_contents('php://input'), true);

if ($input) {
    $message = $input['message'] ?? null;
    $callback_query = $input['callback_query'] ?? null;
    
    if ($message) {
        $text = $message['text'] ?? '';
        $chat_id = $message['chat']['id'];
        $user_id = $message['from']['id'];
        $message_id = $message['message_id'];
        
        // Check if this is a reply to a previous message
        if (isset($message['reply_to_message'])) {
            $reply_to = $message['reply_to_message'];
            $reply_text = $reply_to['text'] ?? '';
            
            // TRX ID handling
            if (strpos($reply_text, 'TRX ID') !== false || strpos($reply_text, 'Transaction ID') !== false) {
                $trx = trim($text);
                if (!preg_match('/^[A-Za-z0-9]+$/', $trx)) {
                    sendMessage($chat_id, "❌ Invalid TRX ID format. Please enter a valid Transaction ID.");
                    sendMessage($chat_id, "⬅️ Back to menu:", main_menu_markup());
                    exit;
                }
                
                $trx_lower = strtolower($trx);
                if (isset($pending_payments[$trx_lower])) {
                    sendMessage($chat_id, "⏳ This TRX ID is already pending admin confirmation.");
                    sendMessage($chat_id, "⬅️ Back to menu:", main_menu_markup());
                    exit;
                }
                
                $pending_payments[$trx_lower] = $user_id;
                
                if (isset($unmatched_payments[$trx_lower])) {
                    $amt = $unmatched_payments[$trx_lower];
                    unset($unmatched_payments[$trx_lower]);
                    $balances[$user_id] = round(($balances[$user_id] ?? 0.0) + $amt, 2);
                    save_data($data);
                    sendMessage($chat_id, "✅ Balance added: {$amt} TK (auto-confirmed)");
                    sendMessage($ADMIN_ID, "✅ Auto-confirmed TRX `{$trx}` for user `{$user_id}`. Amount: {$amt} TK", null, 'Markdown');
                } else {
                    save_data($data);
                    sendMessage($chat_id, "✅ TRX ID received. Awaiting admin confirmation.");
                    sendMessage($ADMIN_ID, "💳 *Payment Request*\nTRX ID: `{$trx}`\nUser ID: `{$user_id}`\n\nForward the bKash/Nagad SMS here to confirm.", null, 'Markdown');
                }
                
                sendMessage($chat_id, "⬅️ Back to menu:", main_menu_markup());
                exit;
            }
            
            // VPN account details handling (admin)
            if ($user_id == $ADMIN_ID && strpos($reply_text, 'VPN account details') !== false) {
                $vpn_name = null;
                foreach ($vpn_prices as $name => $data_item) {
                    if (strpos($reply_text, $name) !== false) {
                        $vpn_name = $name;
                        break;
                    }
                }
                
                if ($vpn_name) {
                    $txt = trim($text);
                    $details = [];
                    $lines = explode("\n", $txt);
                    
                    $required_fields_for_vpn = $product_fields[$vpn_name] ?? ["Gmail", "Password"];
                    $missing_fields = [];
                    
                    foreach ($lines as $line) {
                        if (strpos($line, ':') !== false) {
                            $parts = explode(':', $line, 2);
                            if (count($parts) === 2) {
                                $key = trim($parts[0]);
                                $value = trim($parts[1]);
                                $standardized_key = strtolower(str_replace(" ", "_", $key));
                                $details[$standardized_key] = $value;
                            }
                        }
                    }
                    
                    foreach ($required_fields_for_vpn as $field) {
                        $standardized_field_key = strtolower(str_replace(" ", "_", $field));
                        if (!isset($details[$standardized_field_key]) || empty($details[$standardized_field_key])) {
                            $missing_fields[] = $field;
                        }
                    }
                    
                    if (!empty($missing_fields)) {
                        sendMessage($chat_id, "❌ Invalid format. The following fields are required: " . implode(", ", $missing_fields) . ". Please try again.");
                        sendMessage($chat_id, "⬅️ Back to Admin Menu:", admin_menu_markup());
                        exit;
                    }
                    
                    if (!isset($products[$vpn_name])) {
                        $products[$vpn_name] = [];
                    }
                    $products[$vpn_name][] = $details;
                    save_data($data);
                    
                    $current_stock = count($products[$vpn_name]);
                    sendMessage($chat_id, "✅ Successfully added 1 account for *{$vpn_name}* to stock. Current stock: {$current_stock}", null, 'Markdown');
                    sendMessage($chat_id, "⬅️ Back to Admin Menu:", admin_menu_markup());
                    exit;
                }
            }
        }
        
        // Start command
        if (in_array($text, ['/start', '/admin']) || norm_text($text) == 'admin') {
            ensure_user($user_id);
            if ($user_id == $ADMIN_ID) {
                sendMessage($chat_id, "👋 Welcome Admin! Choose an option:", admin_menu_markup());
            } else {
                sendMessage($chat_id, "👋 Welcome! Choose an option:", main_menu_markup());
            }
        }
        // Show balance
        elseif (norm_text($text) == "💳 balance") {
            ensure_user($user_id);
            sendMessage($chat_id, "💳 Your current balance: " . number_format($balances[$user_id], 2) . "৳", main_menu_markup());
        }
        // Buy products
        elseif (norm_text($text) == "🛒 buy products") {
            $buttons = [];
            foreach ($vpn_prices as $name => $data_item) {
                $price = $data_item["price"];
                $days = $data_item["days"];
                $stock_count = count($products[$name] ?? []);
                $status_icon = $stock_count > 0 ? "✅" : "🔴";
                $buttons[] = [['text' => "{$name} {$days} Days {$price}৳ {$status_icon}", 'callback_data' => "vpn|{$name}"]];
            }
            sendMessage($chat_id, "📋 Available VPNs:", create_inline_keyboard($buttons));
        }
        // My orders
        elseif (norm_text($text) == "📦 my orders") {
            $user_orders = $orders[$user_id] ?? [];
            if (empty($user_orders)) {
                sendMessage($chat_id, "You haven't purchased any VPNs yet! Go to '🛒 Buy Products' to get started.", main_menu_markup());
            } else {
                $order_list_text = "🛍 Your Recent Orders:\n\n";
                $recent_orders = array_slice($user_orders, -5);
                foreach ($recent_orders as $i => $order_item) {
                    $vpn_name = $order_item["vpn_name"] ?? "N/A";
                    $item_details = $order_item["item"] ?? [];
                    $timestamp = $order_item["timestamp"] ?? "N/A";
                    
                    $order_list_text .= ($i + 1) . ". *{$vpn_name}* (Purchased: {$timestamp})\n";
                    
                    $fields_to_display = $product_fields[$vpn_name] ?? ["Gmail", "Password"];
                    foreach ($fields_to_display as $field_name) {
                        $item_key = strtolower(str_replace(" ", "_", $field_name));
                        $value = $item_details[$item_key] ?? 'N/A';
                        $order_list_text .= "  *{$field_name}:* `{$value}`\n";
                    }
                    $order_list_text .= "\n";
                }
                sendMessage($chat_id, $order_list_text, null, 'Markdown');
            }
        }
        // Add balance
        elseif (norm_text($text) == "💰 add balance") {
            $buttons = [
                [['text' => "bKash 🔴", 'callback_data' => "add_balance_bkash"]],
                [['text' => "Nagad 🟠", 'callback_data' => "add_balance_nagad"]]
            ];
            sendMessage($chat_id, "Choose your payment method:", create_inline_keyboard($buttons));
        }
        // Admin features
        elseif ($user_id == $ADMIN_ID) {
            if (norm_text($text) == "📊 total sales") {
                sendMessage($chat_id, "📈 Total Sales Revenue: " . number_format($total_sales, 2) . "৳", admin_menu_markup());
            }
            elseif (norm_text($text) == "📈 current stock") {
                $stock_report = "📦 Current VPN Stock:\n\n";
                $has_stock = false;
                foreach ($vpn_prices as $vpn_name => $vpn_data) {
                    $stock_list = $products[$vpn_name] ?? [];
                    $stock_count = count($stock_list);
                    $stock_report .= "*{$vpn_name}:* {$stock_count} available\n";
                    if ($stock_count > 0) $has_stock = true;
                }
                if (!$has_stock) $stock_report .= "No VPNs currently in stock.";
                sendMessage($chat_id, $stock_report, admin_menu_markup(), 'Markdown');
            }
            elseif (norm_text($text) == "➕ add vpn account") {
                $buttons = [];
                foreach (array_keys($vpn_prices) as $name) {
                    $buttons[] = [['text' => $name, 'callback_data' => "admin_add_vpn|{$name}"]];
                }
                sendMessage($chat_id, "Which VPN account do you want to add stock for?", create_inline_keyboard($buttons));
            }
            elseif (norm_text($text) == "⬅️ main menu (user)") {
                sendMessage($chat_id, "Returning to main user menu.", main_menu_markup());
            }
            // Admin payment parser
            elseif (preg_match('/(trxid|txnid|trnx id).*tk.*(received|prepaid|cash in)/i', $text)) {
                $trx = parse_trx_id($text);
                $amt = parse_amount($text);
                
                if (!$trx || $amt === null) {
                    sendMessage($chat_id, "❌ Could not extract TRX ID or amount from the SMS.");
                } elseif (isset($pending_payments[$trx])) {
                    $uid = $pending_payments[$trx];
                    unset($pending_payments[$trx]);
                    $balances[$uid] = round(($balances[$uid] ?? 0.0) + $amt, 2);
                    save_data($data);
                    sendMessage($uid, "✅ Your balance has been topped up: {$amt} TK\nTransaction ID: `{$trx}`", null, 'Markdown');
                    sendMessage($chat_id, "✅ Auto-confirmed.\nUser: `{$uid}`\nAmount: {$amt} TK\nTRX: `{$trx}`", null, 'Markdown');
                } elseif (!isset($unmatched_payments[$trx])) {
                    $unmatched_payments[$trx] = $amt;
                    save_data($data);
                    sendMessage($chat_id, "⚠ SMS saved. No pending user request found for TRX ID: `{$trx}`. Will auto-confirm when user provides TRX ID.\nAmount: {$amt} TK", null, 'Markdown');
                } else {
                    sendMessage($chat_id, "ℹ️ This TRX ID `{$trx}` is already in unmatched payments.", null, 'Markdown');
                }
            }
            else {
                sendMessage($chat_id, "Did not understand that admin command. Please use the buttons.", admin_menu_markup());
            }
        }
        // Default message handler for users
        else {
            sendMessage($chat_id, "I don't understand that command. Please use the menu buttons.", main_menu_markup());
        }
        
    } elseif ($callback_query) {
        $data = $callback_query['data'];
        $message_id = $callback_query['message']['message_id'];
        $chat_id = $callback_query['message']['chat']['id'];
        $user_id = $callback_query['from']['id'];
        $callback_id = $callback_query['id'];
        
        // VPN selected
        if (strpos($data, 'vpn|') === 0) {
            $vpn_name = substr($data, 4);
            $vpn_info = $vpn_prices[$vpn_name] ?? null;
            
            if (!$vpn_info) {
                editMessageText($chat_id, $message_id, "❌ VPN not found.");
                answerCallbackQuery($callback_id, "VPN not found.", true);
                return;
            }
            
            $price = $vpn_info["price"];
            $days = $vpn_info["days"];
            $bal = $balances[$user_id] ?? 0.0;
            $stock_count = count($products[$vpn_name] ?? []);
            
            $message_text = "🛍 *{$vpn_name}* ({$days} Days)\nPrice: {$price}৳\nYour Balance: " . number_format($bal, 2) . "৳\n\n";
            $buttons = [];
            
            if ($stock_count == 0) {
                answerCallbackQuery($callback_id, "This VPN is currently out of stock. Please choose another.", true);
                $message_text .= "🚫 This VPN is currently *Out of Stock*.";
            } elseif ($bal < $price) {
                answerCallbackQuery($callback_id, "Insufficient balance. Please add funds.", true);
                $message_text .= "💰 Insufficient balance. Please add funds.";
                $buttons[] = [['text' => "➕ Add Balance", 'callback_data' => "add_balance_shortcut"]];
            } else {
                $message_text .= "Ready to purchase!";
                $buttons[] = [['text' => "✅ Buy Now", 'callback_data' => "buy|{$vpn_name}"]];
            }
            
            $buttons[] = [['text' => "❌ Cancel", 'callback_data' => "cancel_vpn_selection"]];
            $buttons[] = [['text' => "🏠 Main Menu", 'callback_data' => "back_to_main_menu"]];
            
            editMessageText($chat_id, $message_id, $message_text, create_inline_keyboard($buttons), 'Markdown');
            answerCallbackQuery($callback_id);
        }
        // Cancel VPN selection
        elseif ($data == "cancel_vpn_selection") {
            editMessageText($chat_id, $message_id, "Selection cancelled. Returning to main menu.");
            sendMessage($chat_id, "Choose an option:", main_menu_markup());
            answerCallbackQuery($callback_id, "Cancelled.");
        }
        // Back to main menu
        elseif ($data == "back_to_main_menu") {
            editMessageText($chat_id, $message_id, "Returning to main menu.");
            sendMessage($chat_id, "Choose an option:", main_menu_markup());
            answerCallbackQuery($callback_id, "Back to main menu.");
        }
        // Add balance shortcut
        elseif ($data == "add_balance_shortcut") {
            $buttons = [
                [['text' => "bKash 🔴", 'callback_data' => "add_balance_bkash"]],
                [['text' => "Nagad 🟠", 'callback_data' => "add_balance_nagad"]]
            ];
            editMessageText($chat_id, $message_id, "Choose your payment method:", create_inline_keyboard($buttons));
            answerCallbackQuery($callback_id, "Redirecting to Add Balance section.");
        }
        // Add balance methods
        elseif (strpos($data, 'add_balance_') === 0) {
            $method = ucfirst(substr($data, 12));
            $buttons = [[['text' => "✅ Payment Done", 'callback_data' => "send_trx"]]];
            
            editMessageText($chat_id, $message_id, 
                "Send money to our {$method} number:\n`{$PAYMENT_NUMBER}`\n\nAfter sending money, tap '✅ Payment Done' and enter your Transaction ID.",
                create_inline_keyboard($buttons), 'Markdown'
            );
            answerCallbackQuery($callback_id, "Showing {$method} payment details.");
        }
        // Send TRX
        elseif ($data == "send_trx") {
            editMessageText($chat_id, $message_id, "📥 Enter your TRX ID:");
            sendMessage($chat_id, "Please reply with your TRX ID:", force_reply_markup());
            answerCallbackQuery($callback_id, "Please send your TRX ID.");
        }
        // Buy VPN
        elseif (strpos($data, 'buy|') === 0) {
            $vpn_name = substr($data, 4);
            $vpn_info = $vpn_prices[$vpn_name] ?? null;
            
            if (!$vpn_info) {
                editMessageText($chat_id, $message_id, "❌ VPN not found.");
                sendMessage($chat_id, "⬅️ Back to menu:", main_menu_markup());
                answerCallbackQuery($callback_id, "VPN not found.", true);
                return;
            }
            
            $price = $vpn_info["price"];
            $user_balance = $balances[$user_id] ?? 0.0;
            $vpn_stock = $products[$vpn_name] ?? [];
            
            if ($user_balance >= $price && count($vpn_stock) > 0) {
                $item = array_shift($vpn_stock);
                $products[$vpn_name] = $vpn_stock;
                $balances[$user_id] = round($user_balance - $price, 2);
                $orders[$user_id][] = [
                    "vpn_name" => $vpn_name,
                    "item" => $item,
                    "timestamp" => date("Y-m-d H:i:s")
                ];
                
                $total_sales += $price;
                save_data($data);
                
                $msg_details = "🎁 Your *{$vpn_name}* VPN details ({$vpn_info['days']} Days ⭐):\n\n";
                $fields_to_display = $product_fields[$vpn_name] ?? ["Gmail", "Password"];
                
                foreach ($fields_to_display as $field_name) {
                    $item_key = strtolower(str_replace(" ", "_", $field_name));
                    $value = $item[$item_key] ?? 'N/A';
                    $msg_details .= "*{$field_name}* ➡ `{$value}`\n";
                }
                
                editMessageText($chat_id, $message_id, $msg_details, null, 'Markdown');
                sendMessage($chat_id, "✅ Purchase successful! You can find this in '📦 My Orders'.", main_menu_markup());
                answerCallbackQuery($callback_id, "Purchase successful!", true);
            } else {
                $error_msg = "";
                if (count($vpn_stock) == 0) {
                    $error_msg = "🚫 This VPN is currently *Out of Stock*.";
                } elseif ($user_balance < $price) {
                    $error_msg = "💰 Insufficient balance. Please add funds.";
                } else {
                    $error_msg = "❌ VPN unavailable or insufficient balance. Please try again.";
                }
                
                editMessageText($chat_id, $message_id, "{$error_msg}\n\n🏠 Returning to main menu.", null, 'Markdown');
                sendMessage($chat_id, "Choose an option:", main_menu_markup());
                answerCallbackQuery($callback_id, $error_msg, true);
            }
        }
        // Admin add VPN
        elseif (strpos($data, 'admin_add_vpn|') === 0) {
            $vpn_name = substr($data, 14);
            $prompt_fields = $product_fields[$vpn_name] ?? ["Gmail", "Password"];
            
            $prompt_text = "You selected *{$vpn_name}*.\n\nPlease send the VPN account details in the following format:\n\n";
            $format_example = "";
            foreach ($prompt_fields as $field) {
                $format_example .= "*{$field}*: your_{$field}_value_here\n";
            }
            
            $prompt_text .= "`" . trim($format_example) . "`";
            
            editMessageText($chat_id, $message_id, $prompt_text, null, 'Markdown');
            sendMessage($chat_id, "Please reply with the account details:", force_reply_markup());
            answerCallbackQuery($callback_id, "Ready to add {$vpn_name} account.");
        }
    }
}

// For web service health check
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    echo "Telegram Bot is running!";
    exit;
}
?>