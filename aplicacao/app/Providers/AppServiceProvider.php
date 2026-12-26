<?php

namespace App\Providers;

use App\Database\Config\LocalMySqlConnector;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind('db.connector.mysql', LocalMySqlConnector::class);
    }
}
