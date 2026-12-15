<?php
require __DIR__.'/src/Client.php';
use Tingfeng\Client;

$client = new Client(getenv('TF_BASE_URL'), getenv('TF_API_KEY_ID'), getenv('TF_API_SECRET'));
echo $client->app()['app']['id'], PHP_EOL;
