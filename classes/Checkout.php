<?php
declare(strict_types=1);
final class Checkout {
 public function __construct(private Backend $backend,private Catalog $catalog,private CheckoutStore $store,private array $config) {}
 public static function owner(): string { return hash('sha256',$_SESSION['guest_id'].'|'.($_SESSION['user']['id']??'guest')); }
 private function checkOrder(array $payload): void {
  if(!empty($payload['isDelivery']) && trim((string)($payload['deliveryAddress']??''))==='') throw new InvalidArgumentException('Enter a delivery address.');
  if(empty($payload['isDelivery']) && ($payload['subtotalAmount']??$payload['totalAmount']??0)<500) throw new InvalidArgumentException('The minimum collection order is £5. Please add more items to your basket.');
 }
 public function prepare(string $method,string $name,string $mode,string $address): string {
  if(!in_array($method,['cash','card'],true)) throw new InvalidArgumentException('Choose a payment method.');
  if(!in_array($mode,['collection','delivery'],true)) throw new InvalidArgumentException('Choose collection or delivery.');
  if(!$_SESSION['basket']) throw new InvalidArgumentException('Your basket is empty.');
  $isDelivery=$mode==='delivery';
  $address=trim($address);
  if($isDelivery && $address==='') throw new InvalidArgumentException('Enter a delivery address.');
  if(!$isDelivery) $address='';
  if(!empty($_SESSION['pending_checkout'])) {
   $old=$this->store->get($_SESSION['pending_checkout'],self::owner());
   if($old['state']!=='complete') {
    $this->checkOrder($old['payload']);
    $matches=$old['payload']['paymentMethod']===$method && $old['payload']['collectionName']===$name && (bool)($old['payload']['isDelivery']??false)===$isDelivery && (string)($old['payload']['deliveryAddress']??'')===$address && $old['payload']['items']===array_values($_SESSION['basket']);
    if(!$matches && $old['state']==='draft') $this->cancelDraft($old['id']);
    elseif(!$matches) throw new InvalidArgumentException('A payment is already in progress for your previous order details. Finish or contact the restaurant before starting another order.');
    else return $old['id'];
   }
  }
  $restaurant=$this->catalog->restaurant(true);
  $isPreorder=!RestaurantHours::isOpen($restaurant) && !empty($_SESSION['preorder']);
  if(isset($restaurant['is_open']) && !RestaurantHours::isOpen($restaurant) && !$isPreorder) throw new InvalidArgumentException('The restaurant is currently closed for orders. Choose Pre-order to order for the next opening.');
  $lines=Basket::reprice($this->catalog);
  if(Basket::total($lines)!==Basket::total($_SESSION['basket'])) { $_SESSION['basket']=$lines; throw new InvalidArgumentException('Menu prices have changed. Please review your updated basket before continuing.'); }
  if(trim($name)==='') throw new InvalidArgumentException('Enter a name for your order.');
  $_SESSION['collection_name']=$name;
  $_SESSION['mode']=$mode; $_SESSION['delivery_address']=$address;
  $subtotal=Basket::total($lines);
  $deliveryFee=$isDelivery && $subtotal<1500?min(595,1500-$subtotal):0;
  $discountAmount=!$isDelivery && $method==='cash' && $subtotal>2000?(int)round($subtotal*0.10):0;
  $total=$subtotal+$deliveryFee-$discountAmount;
  $payload=['items'=>array_values($lines),'subtotalAmount'=>$subtotal,'deliveryFee'=>$deliveryFee,'discountAmount'=>$discountAmount,'totalAmount'=>$total,'currency'=>'gbp','isDelivery'=>$isDelivery,'deliveryAddress'=>$isDelivery?$address:null,'collectionName'=>$name,'paymentMethod'=>$method,'guestUserId'=>empty($_SESSION['user'])?$_SESSION['guest_id']:null];
  if($isPreorder) { $payload['isPreorder']=true; $payload['scheduledFor']=RestaurantHours::nextOpening()->format(DateTimeInterface::ATOM); }
  $this->checkOrder($payload);
  $id=bin2hex(random_bytes(24)); $this->store->create($id,self::owner(),$payload); $_SESSION['pending_checkout']=$id;
  return $id;
 }
 public function cancelDraft(string $id): void {
  $a=$this->attempt($id);
  if(!$this->store->transition($id,'draft','cancelled')) throw new InvalidArgumentException('Payment has already been started. Please finish this checkout or contact the restaurant.');
  unset($_SESSION['pending_checkout']);
 }
 public function attempt(string $id): array { return $this->store->get($id,self::owner()); }
 public function beginPayment(string $id): array {
  $a=$this->attempt($id);
  $this->checkOrder($a['payload']);
  if($a['state']==='cancelled') throw new InvalidArgumentException('This checkout was cancelled.');
  if($a['payload']['paymentMethod']!=='card') throw new InvalidArgumentException('This order uses cash.');
  if($a['payment']) return $a['payment'];
  if(!$this->store->transition($id,'draft','creating')) throw new ServiceException('Payment setup is awaiting reconciliation. Please contact the restaurant before trying again.');
  try {
   $p=$this->backend->call('/payments/sheet','POST',['amount'=>$a['payload']['totalAmount'],'currency'=>'gbp','metadata'=>['orderType'=>empty($a['payload']['isDelivery'])?'collection':'delivery','webCheckoutId'=>$id]]);
   $secret=$p['paymentIntent']??$p['client_secret']??$p['clientSecret']??'';
   $key=$p['publishableKey']??'';
   if(!preg_match('/^pi_[A-Za-z0-9]+_secret_[A-Za-z0-9]+$/',$secret) || !str_starts_with($key,'pk_')) throw new ServiceException('The payment service is not configured correctly. Please contact the restaurant.');
   $safe=['clientSecret'=>$secret,'publishableKey'=>$key,'id'=>explode('_secret_',$secret)[0]];
   $this->store->payment($id,$safe); return $safe;
  } catch(Throwable $e) { $this->store->transition($id,'creating','uncertain'); throw $e; }
 }
 private function finish(string $id,string $order,array $payload): string {
  $this->store->complete($id,$order);
  if(($_SESSION['pending_checkout']??null)===$id) {
   foreach($payload['items'] as $line) {
    $key=hash('sha256',json_encode([$line['id'],$line['optionId'],$line['spiceLevel']]));
    if(isset($_SESSION['basket'][$key])) {
     $_SESSION['basket'][$key]['quantity']-=$line['quantity'];
     if($_SESSION['basket'][$key]['quantity']<=0) unset($_SESSION['basket'][$key]);
    }
   }
   unset($_SESSION['pending_checkout']);
  }
  return $order;
 }
 public function submit(string $id): string {
  $a=$this->attempt($id);
  if($a['state']==='complete') return $this->finish($id,$a['order_id'],$a['payload']);
  $this->checkOrder($a['payload']);
  if($a['state']==='cancelled') throw new InvalidArgumentException('This checkout was cancelled.');
  if(in_array($a['state'],['sending','uncertain','creating'],true)) {
   // Existing Lambda has no idempotency key. Never replay an ambiguous order POST.
   if($a['payment']) foreach($this->backend->call('/orders')['orders']??[] as $order) {
    if(($order['stripe_payment_intent_id']??'')===$a['payment']['id']) { return $this->finish($id,(string)$order['id'],$a['payload']); }
   }
   throw new ServiceException('Your order is awaiting confirmation. Do not place it again. Call 01689 847744 and quote '.substr($id,0,8).'.');
  }
  if($a['payload']['paymentMethod']==='card') {
   if(!$a['payment']) throw new InvalidArgumentException('Please complete the card payment first.');
   $verified=$this->backend->call('/payments/confirm','POST',['paymentIntentId'=>$a['payment']['id']]);
   if(($verified['paymentIntentId']??'')!==$a['payment']['id'] || !in_array($verified['status']??'',['requires_capture','succeeded'],true)) throw new InvalidArgumentException('Payment is not yet authorised. Complete the payment or try again.');
   $a['payload']['stripePaymentIntentId']=$a['payment']['id'];
  }
  if(!$this->store->transition($id,$a['state'],'sending')) throw new ServiceException('This checkout is already being processed.');
  try {
   $r=$this->backend->call('/orders','POST',$a['payload']); $order=(string)($r['orderId']??$r['id']??'');
   if($order==='') throw new ServiceException('Order confirmation was not returned.');
   return $this->finish($id,$order,$a['payload']);
  } catch(Throwable $e) { $this->store->transition($id,'sending','uncertain'); throw new ServiceException('We could not confirm whether your order was received. Please call 01689 847744 before placing another order. Reference: '.substr($id,0,8)); }
 }
}
