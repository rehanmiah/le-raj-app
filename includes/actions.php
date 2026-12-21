<?php
declare(strict_types=1);
if($_SERVER['REQUEST_METHOD']==='POST') {
 try {
  checkCsrf(); $action=input('action',40);
  switch($action) {
   case 'mode':
    $mode=input('mode'); if(!in_array($mode,['collection','delivery'],true)) throw new InvalidArgumentException('Choose collection or delivery.');
    $_SESSION['mode']=$mode; redirect(in_array($page,['home','menu','basket','checkout'],true)?$page:'home');
   case 'login':
    $password=$_POST['password']??''; if(!is_string($password)||strlen($password)>128||$password==='') throw new InvalidArgumentException('Enter your password.');
    $attempts=$_SESSION['login_attempts']??[]; $attempts=array_filter($attempts,fn($t)=>$t>time()-300); if(count($attempts)>=10) throw new InvalidArgumentException('Please wait five minutes before trying again.');
    $attempts[]=time(); $_SESSION['login_attempts']=$attempts;
    $r=$backend->call('/auth/login','POST',['identifier'=>input('identifier'),'password'=>$password]);
    if(empty($r['user']['id']) || empty($r['idToken']) || empty($r['accessToken'])) throw new ServiceException('Sign in returned an incomplete response.');
    if(!empty($_SESSION['pending_checkout'])) throw new InvalidArgumentException('Finish your current guest checkout before signing in.');
    session_regenerate_id(true); $_SESSION['user']=$r['user']; $_SESSION['id_token']=$r['idToken']; $_SESSION['access_token']=$r['accessToken']; $_SESSION['refresh_token']=$r['refreshToken']??'';
    $claims=json_decode(base64_decode(strtr(explode('.',$r['idToken'])[1]??'','-_','+/')),true);
    $_SESSION['token_expires']=(int)($claims['exp']??time()+3600); unset($_SESSION['aws'],$_SESSION['login_attempts']); $_SESSION['csrf']=bin2hex(random_bytes(32));
    try { $backend->call('/orders/transfer-guest','POST',['guestUserId'=>$_SESSION['guest_id']]); } catch(ServiceException $ex) { $_SESSION['flash']='Signed in. Earlier guest orders may take longer to appear.'; }
    redirect('profile');
   case 'register':
    $email=strtolower(input('email')); if(!filter_var($email,FILTER_VALIDATE_EMAIL)) throw new InvalidArgumentException('Enter a valid email address.');
    $phone=preg_replace('/[\s()-]/','',input('phone')); if(str_starts_with($phone,'0')) $phone='+44'.substr($phone,1);
    $password=$_POST['password']??''; if(!is_string($password)||strlen($password)<8||strlen($password)>128) throw new InvalidArgumentException('Use a password of 8–128 characters.');
    $backend->call('/auth/register','POST',['name'=>input('name'),'email'=>$email,'phone'=>$phone,'password'=>$password]); $_SESSION['email']=$email; redirect('verify-email');
   case 'verify-email': case 'resend-code': case 'forgot-password': case 'reset-password':
    $email=strtolower(input('email')); if(!filter_var($email,FILTER_VALIDATE_EMAIL)) throw new InvalidArgumentException('Enter a valid email address.');
    $body=['email'=>$email]; if(in_array($action,['verify-email','reset-password'],true)) $body['code']=input('code',12);
    if($action==='reset-password') { $body['newPassword']=$_POST['password']??''; if(!is_string($body['newPassword'])||strlen($body['newPassword'])<8||strlen($body['newPassword'])>128) throw new InvalidArgumentException('Use a password of 8–128 characters.'); }
    $backend->call('/auth/'.$action,'POST',$body); $_SESSION['email']=$email;
    $_SESSION['flash']=match($action){'verify-email'=>'Email verified. You can now sign in.','resend-code'=>'A new verification code has been requested.','forgot-password'=>'If this email is registered, a reset code has been sent.',default=>'Password reset. You can now sign in.'};
    redirect(match($action){'resend-code'=>'verify-email','forgot-password'=>'reset-password',default=>'login'});
   case 'logout': $_SESSION=[]; session_regenerate_id(true); redirect('home');
   case 'profile': requireUser(); $r=$backend->call('/profile','PUT',['name'=>input('name'),'phone'=>input('phone'),'nickname'=>input('nickname')]); $_SESSION['user']=array_merge($_SESSION['user'],$r['user']??[]); $_SESSION['flash']='Your profile has been updated.'; redirect('profile');
   case 'address-save': requireUser(); $id=input('id'); $backend->call('/addresses'.($id?'/'.rawurlencode($id):''),$id?'PUT':'POST',['label'=>input('label'),'streetAddress'=>input('streetAddress'),'city'=>input('city'),'postcode'=>input('postcode'),'isDefault'=>isset($_POST['isDefault'])]); redirect('addresses');
   case 'address-delete': requireUser(); $backend->call('/addresses/'.rawurlencode(input('id')),'DELETE'); redirect('addresses');
   case 'payment-delete': requireUser(); $backend->call('/payment-methods/'.rawurlencode(input('id')),'DELETE'); redirect('payment-methods');
   case 'item-control':
    $spice=filter_var(input('spice'),FILTER_VALIDATE_INT);
    if($spice===false) throw new InvalidArgumentException('Invalid spice level.');
    Basket::control($catalog,input('id'),input('option'),$spice,input('operation'),input('aggregate')==='1');
    $returnPage=input('returnPage'); if(!in_array($returnPage,['home','menu','product','basket','checkout'],true)) $returnPage='menu';
    $params=[]; if($returnPage==='product') $params['id']=input('id');
    foreach(['category','q'] as $parameter) if(input($parameter)!=='') $params[$parameter]=input($parameter);
    redirect($returnPage,$params);
   case 'add': Basket::add($catalog,input('id'),input('option'),filter_var(input('spice'),FILTER_VALIDATE_INT)!==false?(int)input('spice'): -1,(int)input('quantity')); $_SESSION['flash']='Added to your basket.'; redirect('menu',['category'=>input('category')]);
   case 'quantity': $key=input('key'); $qty=filter_var(input('quantity'),FILTER_VALIDATE_INT); if($qty===false||$qty<0||$qty>50) throw new InvalidArgumentException('Choose a quantity from 0 to 50.'); if(isset($_SESSION['basket'][$key])) { if($qty===0) unset($_SESSION['basket'][$key]); else $_SESSION['basket'][$key]['quantity']=$qty; } redirect('basket');
   case 'clear': $_SESSION['basket']=[]; redirect('basket');
   case 'checkout': $checkout=new Checkout($backend,$catalog,new CheckoutStore($config['store']),$config); $id=$checkout->prepare(input('payment'),input('collectionName'),input('mode'),input('deliveryAddress')); if(input('payment')==='cash') { $order=$checkout->submit($id); redirect('order-confirmation',['id'=>$order]); } redirect('payment',['id'=>$id]);
   case 'cancel-checkout': $checkout=new Checkout($backend,$catalog,new CheckoutStore($config['store']),$config); $checkout->cancelDraft(input('id')); redirect('checkout');
   case 'place-order': $checkout=new Checkout($backend,$catalog,new CheckoutStore($config['store']),$config); $id=$checkout->submit(input('id')); redirect('order-confirmation',['id'=>$id]);
   default: http_response_code(400); throw new InvalidArgumentException('Unknown form action.');
  }
 } catch(ServiceException|InvalidArgumentException $ex) { $error=$ex->getMessage(); }
 catch(Throwable $ex) { error_log('Palace request failed: '.get_class($ex)); $error='Something went wrong. Please try again or contact the restaurant.'; }
}
