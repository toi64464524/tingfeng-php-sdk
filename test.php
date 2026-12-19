<?php
require __DIR__.'/src/Client.php';
use Tingfeng\Client;

if (!getenv('TF_TEST_HEADERS') || !str_starts_with(getenv('TF_BASE_URL'),'http://127.0.0.1:')) throw new Exception('仅允许本机测试');
$client = new Client(getenv('TF_BASE_URL'), getenv('TF_API_KEY_ID'), getenv('TF_API_SECRET'));
echo $client->app()['app']['id'], PHP_EOL;
$address = '0x1111111111111111111111111111111111111111';
$client->events();
$page = $client->addresses(25);
if ($page['next_after_id']) $page = $client->addresses(25, $page['next_after_id']);

$result = $client->batchCreateAddresses([
    ["address" => "0x1111111111111111111111111111111111111111"],
    ["address" => "0x2222222222222222222222222222222222222222", "min_income_usd" => "5", "min_expense_usd" => "2.50"]
]);
if ($result['results'][1]['status'] !== 201) throw new Exception('batchCreateAddresses 返回异常');
$result = $client->batchUpdateAddresses([
    ["id" => "monitor_A", "own_state" => "paused"],
    ["id" => "monitor_B", "own_state" => "active", "min_income_usd" => "1", "min_expense_usd" => "2.50"]
]);
if ($result['results'][1]['status'] !== 200) throw new Exception('batchUpdateAddresses 返回异常');
$result = $client->batchDeleteAddresses([
    ["id" => "monitor_A"],
    ["id" => "monitor_B"]
]);
if ($result['results'][1]['status'] !== 404) throw new Exception('batchDeleteAddresses 返回异常');
$result = $client->batchQueryAddresses([
    ["id" => "monitor_A"],
    ["id" => "monitor_B"]
]);
if ($result['results'][1]['status'] !== 200) throw new Exception('batchQueryAddresses 返回异常');
$batch = $client->batchAddresses('query', [['id'=>'monitor_A'], ['id'=>'monitor_B']]);
if ($batch['results'][1]['status'] !== 404) throw new Exception('分项错误丢失');
$client->createAddress($address);
$client->updateAddress('monitor_X', ['expires_at'=>1893456000,'min_income_usd'=>'1', 'min_expense_usd'=>'2.50','transaction_types'=>['normal']]);
$client->deleteAddress('monitor_X');
$item = $client->createAddress(['address'=>$address, 'custom_reference'=>'客户-42',
    'event_codes'=>['ethereum.usdt.income'],
    Client::MIN_INCOME_USD=>"0.10", Client::MIN_EXPENSE_USD=>"2.50", 'transaction_types'=>[Client::TRANSACTION_NORMAL]])['monitor'];
$key = $item['id'];
$detail = $client->address($key)['monitor'];
$paused = $client->updateAddress($key, ['rule_version'=>$detail['rule_version'], 'rule_mode'=>'inherit','expires_at'=>'2030-01-01T00:00:00.000Z',Client::MIN_INCOME_USD=>'0.25', Client::MIN_EXPENSE_USD=>'2.50', 'own_state'=>'paused'])['monitor'];
$client->deleteAddress($key, ['rule_version'=>$paused['rule_version']]);
try { $client->address('missing'); throw new Exception(); }
catch (Tingfeng\ApiError $e) { if ($e->getCode() !== 404) throw $e; }
$headers = json_decode(getenv('TF_TEST_HEADERS'),true);
$body = getenv('TF_TEST_BODY');
$batch = Client::verifyWebhook(getenv('TF_WEBHOOK_KEY_ID'), getenv('TF_WEBHOOK_SECRET'), $headers, $body);
if ($batch['notifications'][0]['event'][Client::AMOUNT_USD] !== '0.123456789123456789' || $batch['notifications'][1]['event'][Client::AMOUNT_USD] !== null) throw new Exception();
if (array_column($batch['notifications'], 'transaction_type') !== [Client::TRANSACTION_NORMAL, Client::TRANSACTION_INTERNAL]) throw new Exception();
if ($batch['request_id'] !== 'batch1') throw new Exception();
try { Client::verifyWebhook('hook_demo',getenv('TF_WEBHOOK_SECRET'),$headers,$body.' '); throw new Exception(); }
catch (InvalidArgumentException) {}
