<?php
declare(strict_types=1);
$config = require __DIR__ . '/config.php';
foreach (['Http','Reviews','SigV4','Backend','Catalog','Basket','RestaurantHours','CheckoutStore','Checkout'] as $class) require_once dirname(__DIR__) . '/classes/' . $class . '.php';
ini_set('display_errors', '0');
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
session_name('palace_session');
session_set_cookie_params(['lifetime'=>0,'path'=>'/','secure'=>$config['secure_cookie'],'httponly'=>true,'samesite'=>'Lax']);
$sessionPath = rtrim($config['store'], DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'sessions';
if (!is_dir($sessionPath) && !mkdir($sessionPath, 0700, true) && !is_dir($sessionPath)) {
    throw new RuntimeException('Session storage is unavailable.');
}
if (!is_writable($sessionPath)) {
    throw new RuntimeException('Session storage is not writable.');
}
session_save_path($sessionPath);
session_start();
if (isset($_SESSION['last_seen']) && $_SESSION['last_seen'] < time() - 7200) { $_SESSION = []; session_regenerate_id(true); }
$_SESSION['last_seen'] = time();
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));
$_SESSION['guest_id'] ??= uuid();
$_SESSION['basket'] ??= [];
$_SESSION['mode'] ??= 'collection';
$_SESSION['delivery_address'] ??= '';
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header("Content-Security-Policy: default-src 'self'; script-src 'self' https://js.stripe.com; style-src 'self'; img-src 'self' https: data:; media-src 'self'; frame-src https://js.stripe.com https://hooks.stripe.com; connect-src 'self' https://api.stripe.com; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'");
if ($config['secure_cookie']) header('Strict-Transport-Security: max-age=31536000');
$backend = new Backend($config);
$catalog = new Catalog($backend);
$restaurantStatus = ['known'=>false,'open'=>false,'data'=>[]];
try {
    $restaurantStatus['data']=$catalog->restaurant();
    $restaurantStatus['known']=array_key_exists('is_open',$restaurantStatus['data']);
    $restaurantStatus['open']=RestaurantHours::isOpen($restaurantStatus['data']);
} catch (Throwable $ex) {
    // Keep the site available when status lookup fails; order submission still checks live status.
}
function uuid(): string { $b=random_bytes(16); $b[6]=chr((ord($b[6])&15)|64); $b[8]=chr((ord($b[8])&63)|128); $h=bin2hex($b); return substr($h,0,8).'-'.substr($h,8,4).'-'.substr($h,12,4).'-'.substr($h,16,4).'-'.substr($h,20); }
function e(mixed $value): string { return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function url(string $page, array $params = []): string { return '/?' . http_build_query(['page'=>$page] + $params); }
function redirect(string $page, array $params = []): never { header('Location: ' . url($page, $params), true, 303); exit; }
function input(string $name, int $max = 500): string { $v=$_POST[$name] ?? ''; if (!is_string($v) || strlen($v)>$max) throw new InvalidArgumentException('Invalid form field.'); return trim($v); }
function csrf(): string { return '<input type="hidden" name="csrf" value="' . e($_SESSION['csrf']) . '">'; }
function checkCsrf(): void { if (!is_string($_POST['csrf'] ?? null) || !hash_equals($_SESSION['csrf'], $_POST['csrf'])) { http_response_code(403); throw new InvalidArgumentException('This form has expired. Reload the page and try again.'); } }
function money(int $pence): string { return '£' . number_format($pence / 100, 2); }
function requireUser(): void { if (empty($_SESSION['user'])) throw new ServiceException('Please sign in to manage your account.', 401); }
function imageUrl(mixed $value): string { $v=(string)$value; if (filter_var($v,FILTER_VALIDATE_URL) && parse_url($v,PHP_URL_SCHEME)==='https') return $v; $name=basename($v); if ($name && is_file(dirname(__DIR__).'/assets/images/'.$name)) return '/assets/images/'.rawurlencode($name); return '/assets/images/center-back-img.jpeg'; }
function formStart(string $action, string $page, array $fields=[], bool $inline=false): void { echo '<form'.($inline?' data-inline':'').' method="post" action="'.e(url($page, is_string($_GET['id']??null)?['id'=>$_GET['id']]:[])).'">'.csrf().'<input type="hidden" name="action" value="'.e($action).'">'; foreach($fields as $k=>$v) echo '<input type="hidden" name="'.e($k).'" value="'.e($v).'">'; }
function field(string $name,string $label,string $type='text',string $value='',bool $required=true): void { echo '<label>'.e($label).'<input name="'.e($name).'" type="'.e($type).'" value="'.e($value).'" '.($required?'required':'').' maxlength="500"'.($type==='password'?' minlength="8" autocomplete="new-password"':'').'></label>'; }
