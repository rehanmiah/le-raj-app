<?php
declare(strict_types=1);
class ServiceException extends RuntimeException {}
class Http {
 public function request(string $url, string $method, array $headers, string $body = ''): array {
  if (parse_url($url, PHP_URL_SCHEME) !== 'https') throw new ServiceException('Secure backend URL required.');
  $ch = curl_init($url);
  $lines = []; foreach ($headers as $k => $v) $lines[] = "$k: $v";
  curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST=>$method, CURLOPT_HTTPHEADER=>$lines, CURLOPT_RETURNTRANSFER=>true, CURLOPT_CONNECTTIMEOUT=>8, CURLOPT_TIMEOUT=>25, CURLOPT_FOLLOWLOCATION=>false, CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS]);
  if ($method !== 'GET') curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
  $raw = curl_exec($ch); $status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
  if ($raw === false) throw new ServiceException('The ordering service could not be reached. Please try again.');
  $data = json_decode($raw, true);
  if ($status < 200 || $status >= 300) {
   // Do not reflect upstream diagnostics, database errors, tokens or credentials.
   $messages = [400=>'Please check the details you entered.',401=>'Please sign in again or check your login details.',403=>'Access denied. Check that your email is verified.',404=>'The requested item could not be found.',409=>'This account or record already exists.',410=>'The code has expired. Request a new code.',429=>'Too many attempts. Please wait and try again.'];
   throw new ServiceException($messages[$status] ?? 'The ordering service is temporarily unavailable.', $status);
  }
  if (!is_array($data)) throw new ServiceException('The ordering service returned an invalid response.');
  return $data;
 }
}
