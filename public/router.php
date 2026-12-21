<?php
// Development only: php -S 127.0.0.1:8080 -t public public/router.php
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if(str_starts_with($path,'/assets/')) {
 $base=realpath(dirname(__DIR__).'/assets'); $file=realpath(dirname(__DIR__).rawurldecode($path));
 if(!$file || !str_starts_with($file,$base.DIRECTORY_SEPARATOR) || !is_file($file)) { http_response_code(404); exit; }
 $mime=['css'=>'text/css','js'=>'application/javascript','png'=>'image/png','jpg'=>'image/jpeg','jpeg'=>'image/jpeg','webp'=>'image/webp','mp4'=>'video/mp4','svg'=>'image/svg+xml'];
 $ext=strtolower(pathinfo($file,PATHINFO_EXTENSION)); if(!isset($mime[$ext])) { http_response_code(404); exit; }
 header('Content-Type: '.$mime[$ext]); header('Content-Length: '.filesize($file)); readfile($file); exit;
}
if($path==='/api/payment.php') { require __DIR__.'/api/payment.php'; exit; }
if($path!=='/' && $path!=='/index.php') { http_response_code(404); echo 'Not found'; exit; }
require __DIR__.'/index.php';
