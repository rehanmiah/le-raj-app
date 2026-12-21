<?php
declare(strict_types=1);
class Catalog {
 private array $memory = [];
 public function __construct(private Backend $backend) {}
 public function get(string $path, bool $fresh=false): array {
  if (!$fresh && isset($this->memory[$path])) return $this->memory[$path];
  $cache = $_SESSION['catalog'][$path] ?? null;
  if (!$fresh && $cache && $cache['at'] > time()-120) return $this->memory[$path] = $cache['data'];
  $data=$this->backend->call($path);
  $_SESSION['catalog'][$path]=['at'=>time(),'data'=>$data];
  return $this->memory[$path]=$data;
 }
 public function items(bool $fresh=false): array { return $this->get('/menu',$fresh)['items'] ?? []; }
 public function restaurant(bool $fresh=false): array { $data=$this->get('/restaurant',$fresh); return $data['restaurant'] ?? $data; }
 public function item(string $id, bool $fresh=false): array {
  foreach($this->items($fresh) as $item) if ((string)$item['id']===$id) {
   if (isset($item['is_active']) && !$item['is_active']) break;
   return $item;
  }
  throw new InvalidArgumentException('This dish is no longer available.');
 }
 public function option(string $id): array { foreach($this->get('/submenu')['items'] ?? [] as $option) if((string)$option['id']===$id) return $option; throw new InvalidArgumentException('Please choose an available option.'); }
 // Database flag only; customer spice selections do not mark the dish as spicy.
 public static function spicy(array $item): bool { return in_array($item['is_spicy'] ?? $item['spicy'] ?? null,[true,1,'1'],true); }
 public static function classic(array $item): bool { return strcasecmp(trim($item['category'] ?? ''),'Classic Dishes')===0; }
}
