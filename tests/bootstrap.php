<?php

require dirname(__DIR__).'/vendor/autoload.php';

$_SERVER['APP_KEY'] = $_ENV['APP_KEY'] = 'base64:'.base64_encode(random_bytes(32));
