<?php

return ['default' => env('MAIL_MAILER', 'smtp'), 'mailers' => ['smtp' => ['transport' => 'smtp', 'scheme' => env('MAIL_SCHEME'), 'host' => env('MAIL_HOST', 'mailpit'), 'port' => env('MAIL_PORT', 1025), 'username' => env('MAIL_USERNAME'), 'password' => env('MAIL_PASSWORD'), 'timeout' => 10, 'local_domain' => 'fitnext.test'], 'log' => ['transport' => 'log'], 'array' => ['transport' => 'array']], 'from' => ['address' => env('MAIL_FROM_ADDRESS', 'hello@fitnext.test'), 'name' => env('MAIL_FROM_NAME', 'FitNext')]];
