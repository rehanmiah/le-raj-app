<?php
declare(strict_types=1);
final class Reviews {
 public function __construct(private Backend $backend,private array $config,private Http $http=new Http()) {}
 public function get(): array {
  if(empty($this->config['google_key'])) return $this->backend->call('/reviews');
  $raw=$this->http->request('https://places.googleapis.com/v1/places/'.rawurlencode($this->config['google_place']),'GET',['X-Goog-Api-Key'=>$this->config['google_key'],'X-Goog-FieldMask'=>'rating,userRatingCount,reviews']);
  $reviews=[];
  foreach($raw['reviews']??[] as $r) $reviews[]=['name'=>$r['authorAttribution']['displayName']??'Anonymous','rating'=>$r['rating']??0,'text'=>$r['text']['text']??'','relativePublishTimeDescription'=>$r['relativePublishTimeDescription']??'','publishTime'=>$r['publishTime']??''];
  usort($reviews,fn($a,$b)=>strcmp($b['publishTime'],$a['publishTime']));
  return ['rating'=>$raw['rating']??0,'userRatingCount'=>$raw['userRatingCount']??0,'reviews'=>$reviews];
 }
}
