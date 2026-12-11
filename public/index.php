<?php
// public/index.php
declare(strict_types=1);

use App\Foundation\Application;
use App\Http\Request;

/** @var Application $app */
$app = require dirname(__DIR__) . '/bootstrap/app.php';
$app->handleHttp(Request::capture(...));