<?php
declare(strict_types=1);
final class Basket {
 public static function pence(mixed $amount): int { if (!is_numeric($amount) || (float)$amount<0 || (float)$amount>100000) throw new InvalidArgumentException('Invalid menu price.'); return (int)round((float)$amount*100); }
 public static function line(Catalog $catalog, string $id, string $optionId, int $spice, int $quantity): array {
  if ($quantity<1 || $quantity>50 || $spice<0 || $spice>2) throw new InvalidArgumentException('Please choose a valid quantity and spice level.');
  $item=$catalog->item($id);
  $option=null;
  if(Catalog::classic($item)) $option=$catalog->option($optionId);
  elseif($optionId!=='') throw new InvalidArgumentException('This dish has no submenu.');
  $unit=self::pence($item['price'])+($option?self::pence($option['price']):0);
  return ['id'=>$id,'name'=>$item['name'],'image'=>$item['image_id']??'','optionId'=>$optionId,'optionName'=>$option['name']??'','spiceLevel'=>$spice,'quantity'=>$quantity,'unit'=>$unit,'price'=>$unit/100,'subMenuSelections'=>$option?[['id'=>$option['id'],'name'=>$option['name'],'price'=>(float)$option['price'],'quantity'=>1]]:[]];
 }
 public static function add(Catalog $catalog,string $id,string $option,int $spice,int $qty): void {
  $key=hash('sha256',json_encode([$id,$option,$spice]));
  $qty += $_SESSION['basket'][$key]['quantity'] ?? 0;
  $_SESSION['basket'][$key]=self::line($catalog,$id,$option,$spice,$qty);
 }
 public static function key(string $id,string $option,int $spice): string { return hash('sha256',json_encode([$id,$option,$spice])); }
 public static function selectedSpice(string $id,string $option=''): int { return (int)($_SESSION['spice_choices'][$id.'|'.$option]??0); }
 public static function control(Catalog $catalog,string $id,string $option,int $spice,string $operation,bool $aggregate=false): void {
  if($spice<0||$spice>2||!in_array($operation,['increase','decrease','spice'],true)) throw new InvalidArgumentException('Invalid item control.');
  $item=$catalog->item($id);
  $aggregate=$aggregate&&Catalog::classic($item)&&$option==='';
  if(!$aggregate) self::line($catalog,$id,$option,$spice,1);
  $key=self::key($id,$option,$spice);
  if($operation==='increase') {
   if($aggregate) throw new InvalidArgumentException('Choose an option for this dish.');
   self::add($catalog,$id,$option,$spice,1);
  } elseif($operation==='decrease') {
   if($aggregate) foreach(array_reverse($_SESSION['basket'],true) as $k=>$line) if($line['id']===$id) {$key=$k;break;}
   if(isset($_SESSION['basket'][$key])) { $_SESSION['basket'][$key]['quantity']--; if($_SESSION['basket'][$key]['quantity']<=0) unset($_SESSION['basket'][$key]); }
  } else {
   $next=($spice+1)%3;
   if(!$aggregate && isset($_SESSION['basket'][$key])) {
    $target=self::key($id,$option,$next);
    $quantity=$_SESSION['basket'][$key]['quantity']+($_SESSION['basket'][$target]['quantity']??0);
    $new=self::line($catalog,$id,$option,$next,$quantity);
    unset($_SESSION['basket'][$key]); $_SESSION['basket'][$target]=$new;
   }
   $spice=$next;
  }
  $_SESSION['spice_choices'][$id.'|'.$option]=$spice;
 }
 public static function total(array $lines): int { $sum=0; foreach($lines as $line) $sum+=$line['unit']*$line['quantity']; return $sum; }
 public static function reprice(Catalog $catalog): array {
  $catalog->items(true); $catalog->get('/submenu',true);
  $lines=[]; foreach($_SESSION['basket'] as $key=>$old) $lines[$key]=self::line($catalog,$old['id'],$old['optionId'],$old['spiceLevel'],$old['quantity']);
  return $lines;
 }
}
