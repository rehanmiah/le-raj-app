<?php
declare(strict_types=1);
require dirname(__DIR__) . '/includes/bootstrap.php';
$pages=['home','menu','product','basket','checkout','payment','profile','login','register','verify-email','forgot-password','reset-password','account-settings','addresses','payment-methods','orders','order-detail','order-confirmation','reviews'];
$page=is_string($_GET['page']??null)?$_GET['page']:'home';
if(!in_array($page,$pages,true)) { http_response_code(404); $page='not-found'; }
if($page==='menu' && ($_GET['preorder']??null)==='1') $_SESSION['preorder']=true;
$error=null;
require dirname(__DIR__).'/includes/actions.php';
require dirname(__DIR__).'/includes/header.php';
try { require dirname(__DIR__).'/includes/screens.php'; }
catch(ServiceException|InvalidArgumentException $ex) { echo '<section class="card empty"><h1>Unable to load this screen</h1><p role="alert">'.e($ex->getMessage()).'</p><a class="button" href="'.e(url($page)).'">Try again</a> <a href="tel:01689847744">Call LE RAJ</a></section>'; }
catch(Throwable $ex) { error_log('Palace screen failed: '.get_class($ex)); echo '<section class="card"><h1>Temporarily unavailable</h1><p>Please try again shortly.</p></section>'; }
require dirname(__DIR__).'/includes/footer.php';
