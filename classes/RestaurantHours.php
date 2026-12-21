<?php
declare(strict_types=1);
final class RestaurantHours {
 private const TIMEZONE='Europe/London';

 public static function isOpen(array $restaurant): bool {
  return in_array($restaurant['is_open']??null,[true,1,'1','true','open'],true);
 }

 public static function nextOpening(?DateTimeImmutable $now=null): DateTimeImmutable {
  $zone=new DateTimeZone(self::TIMEZONE);
  $now=($now??new DateTimeImmutable('now',$zone))->setTimezone($zone);
  $opening=$now->setTime(17,0,0);
  if($now >= $opening) $opening=$opening->modify('+1 day');
  return $opening;
 }

 public static function label(?DateTimeImmutable $opening=null): string {
  return ($opening??self::nextOpening())->format('l j F \\a\\t g:i a');
 }
}
