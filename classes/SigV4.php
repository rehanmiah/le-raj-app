<?php
declare(strict_types=1);
final class SigV4 {
 public static function sign(string $url, string $method, string $body, array $headers, array $credentials, string $region, string $service = 'lambda', ?string $date = null): array {
  $date ??= gmdate('Ymd\THis\Z');
  $parts = parse_url($url);
  $headers = array_change_key_case($headers, CASE_LOWER);
  $headers['host'] = $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
  $headers['x-amz-date'] = $date;
  if (!empty($credentials['SessionToken'])) $headers['x-amz-security-token'] = $credentials['SessionToken'];
  ksort($headers, SORT_STRING);
  $canonicalHeaders = ''; foreach ($headers as $key => $value) $canonicalHeaders .= $key . ':' . preg_replace('/\s+/', ' ', trim((string)$value)) . "\n";
  $query = [];
  foreach (explode('&', $parts['query'] ?? '') as $pair) {
   if ($pair === '') continue;
   $kv = explode('=', $pair, 2);
   $query[] = rawurlencode(rawurldecode($kv[0])) . '=' . rawurlencode(rawurldecode($kv[1] ?? ''));
  }
  sort($query, SORT_STRING);
  $path = implode('/', array_map(fn($s) => rawurlencode(rawurldecode($s)), explode('/', $parts['path'] ?? '/')));
  $signed = implode(';', array_keys($headers));
  $canonical = implode("\n", [strtoupper($method), $path, implode('&', $query), $canonicalHeaders, $signed, hash('sha256', $body)]);
  $day = substr($date, 0, 8); $scope = "$day/$region/$service/aws4_request";
  $key = 'AWS4' . $credentials['SecretKey'];
  foreach ([$day, $region, $service, 'aws4_request'] as $value) $key = hash_hmac('sha256', $value, $key, true);
  $signature = hash_hmac('sha256', "AWS4-HMAC-SHA256\n$date\n$scope\n" . hash('sha256', $canonical), $key);
  $headers['authorization'] = 'AWS4-HMAC-SHA256 Credential=' . $credentials['AccessKeyId'] . "/$scope, SignedHeaders=$signed, Signature=$signature";
  return $headers;
 }
}
