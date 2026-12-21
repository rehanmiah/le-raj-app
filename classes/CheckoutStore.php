<?php
declare(strict_types=1);
final class CheckoutStore {
 private PDO $db;
 public function __construct(string $directory) {
  if(!is_dir($directory) && !mkdir($directory,0700,true)) throw new RuntimeException('Cannot create private storage.');
  $file=$directory.'/checkout.sqlite';
  $this->db=new PDO('sqlite:'.$file,null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
  chmod($file,0600);
  $this->db->exec('PRAGMA busy_timeout=5000');
  $this->db->exec('CREATE TABLE IF NOT EXISTS attempts (id TEXT PRIMARY KEY, owner TEXT NOT NULL, state TEXT NOT NULL, payload TEXT NOT NULL, payment TEXT, order_id TEXT, created_at INTEGER NOT NULL)');
 }
 public function create(string $id,string $owner,array $payload): void { $s=$this->db->prepare('INSERT INTO attempts (id,owner,state,payload,created_at) VALUES (?, ?, ?, ?, ?)'); $s->execute([$id,$owner,'draft',json_encode($payload,JSON_THROW_ON_ERROR),time()]); }
 public function get(string $id,string $owner): array { $s=$this->db->prepare('SELECT * FROM attempts WHERE id=? AND owner=?'); $s->execute([$id,$owner]); $r=$s->fetch(PDO::FETCH_ASSOC); if(!$r) throw new InvalidArgumentException('Checkout not found in this session.'); $r['payload']=json_decode($r['payload'],true,512,JSON_THROW_ON_ERROR); $r['payment']=$r['payment']?json_decode($r['payment'],true,512,JSON_THROW_ON_ERROR):null; return $r; }
 public function transition(string $id,string $from,string $to): bool { $s=$this->db->prepare('UPDATE attempts SET state=? WHERE id=? AND state=?'); $s->execute([$to,$id,$from]); return $s->rowCount()===1; }
 public function payment(string $id,array $payment): void { $s=$this->db->prepare('UPDATE attempts SET payment=?,state=? WHERE id=? AND state=?'); $s->execute([json_encode($payment,JSON_THROW_ON_ERROR),'ready',$id,'creating']); }
 public function complete(string $id,string $order): void { $s=$this->db->prepare('UPDATE attempts SET order_id=?,state=? WHERE id=?'); $s->execute([$order,'complete',$id]); }
}
