<?php
declare(strict_types=1);
class Backend {
 public function __construct(private array $config, private Http $http = new Http()) {}
 private function cognito(string $action, array $body): array {
  return $this->http->request('https://cognito-identity.' . $this->config['region'] . '.amazonaws.com/', 'POST', ['Content-Type'=>'application/x-amz-json-1.1','X-Amz-Target'=>'AWSCognitoIdentityService.' . $action], json_encode($body, JSON_THROW_ON_ERROR));
 }
 private function credentials(): array {
  $cached = $_SESSION['aws'] ?? [];
  if (($cached['Expiration'] ?? 0) > time() + 300) return $cached;
  $logins = [];
  if (!empty($_SESSION['user'])) {
   if (($_SESSION['token_expires'] ?? 0) < time() + 60) {
    if (!$this->config['client_id'] || empty($_SESSION['refresh_token'])) throw new ServiceException('Your secure session has expired. Please sign in again.', 401);
    $result = $this->http->request('https://cognito-idp.' . $this->config['region'] . '.amazonaws.com/', 'POST', ['Content-Type'=>'application/x-amz-json-1.1','X-Amz-Target'=>'AWSCognitoIdentityProviderService.InitiateAuth'], json_encode(['AuthFlow'=>'REFRESH_TOKEN_AUTH','ClientId'=>$this->config['client_id'],'AuthParameters'=>['REFRESH_TOKEN'=>$_SESSION['refresh_token']]], JSON_THROW_ON_ERROR));
    $_SESSION['id_token'] = $result['AuthenticationResult']['IdToken'];
    $_SESSION['access_token'] = $result['AuthenticationResult']['AccessToken'];
    $_SESSION['token_expires'] = time() + (int)($result['AuthenticationResult']['ExpiresIn'] ?? 3600);
   }
   $logins['Logins'] = ['cognito-idp.' . $this->config['region'] . '.amazonaws.com/' . $this->config['user_pool']=>$_SESSION['id_token']];
  }
  $identity = $this->cognito('GetId', ['IdentityPoolId'=>$this->config['identity_pool']] + $logins);
  $data = $this->cognito('GetCredentialsForIdentity', ['IdentityId'=>$identity['IdentityId']] + $logins);
  $creds = $data['Credentials'] ?? [];
  if (empty($creds['AccessKeyId']) || empty($creds['SecretKey']) || empty($creds['SessionToken'])) throw new ServiceException('Secure connection could not be established.');
  return $_SESSION['aws'] = $creds;
 }
 public function stripePublishableKey(): string {
  $tenantId = (string)($this->config['tenant_id'] ?? '');
  if (!preg_match('/^\d{1,20}$/', $tenantId)) throw new LogicException('Invalid PALACE_TENANT_ID configuration');
  $cached = $_SESSION['tenant_stripe_publishable_keys'][$tenantId] ?? null;
  if (is_array($cached) && ($cached['expires'] ?? 0) > time() && preg_match('/^pk_(test|live)_[A-Za-z0-9]+$/', (string)($cached['value'] ?? ''))) {
   return $cached['value'];
  }
  try {
   $response = $this->call('/payments/sheet', 'POST', ['configOnly'=>true]);
   $key = $response['publishableKey'] ?? '';
   if (!preg_match('/^pk_(test|live)_[A-Za-z0-9]+$/', $key)) throw new ServiceException('Tenant payment configuration is invalid.');
   $_SESSION['tenant_stripe_publishable_keys'][$tenantId] = ['value'=>$key,'expires'=>time()+300];
   return $key;
  } catch (Throwable $ex) {
   error_log('[palace] Tenant Stripe publishable key lookup failed: '.get_class($ex).' code='.(string)$ex->getCode());
   return '';
  }
 }
 public function call(string $path, string $method = 'GET', ?array $payload = null): array {
  if (!preg_match('~^/[a-z0-9/_?=&.%-]+$~i', $path)) throw new LogicException('Invalid backend route');
  $url = $this->config['api_url'] . $path;
  $body = $payload === null ? '' : json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
  $headers = ['content-type'=>'application/json'];
  $tenantId = (string)($this->config['tenant_id'] ?? '');
  if (!preg_match('/^\d{1,20}$/', $tenantId)) throw new LogicException('Invalid PALACE_TENANT_ID configuration');
  $headers['x-tenant-id'] = $tenantId;
  if (!empty($_SESSION['user']['id'])) {
   $headers['x-user-id'] = (string)$_SESSION['user']['id'];
   if (!empty($_SESSION['access_token'])) $headers['authorization'] = 'Bearer ' . $_SESSION['access_token'];
  }
  if (!empty($_SESSION['guest_id'])) $headers['x-guest-user-id'] = $_SESSION['guest_id'];
  // Never accept identity headers, arbitrary destinations or credentials from the browser.
  $signed = SigV4::sign($url, $method, $body, $headers, $this->credentials(), $this->config['region'], $this->config['api_sigv4_service'] ?? 'execute-api');
  return $this->http->request($url, $method, $signed, $body);
 }
}
