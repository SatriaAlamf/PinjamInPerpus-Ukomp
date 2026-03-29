<?php

namespace App\Providers;

use App\Events\NotificationTriggered;
use App\Listeners\QueueNotificationDispatch;
use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;

class EventServiceProvider extends ServiceProvider
{
    protected $listen = [
        NotificationTriggered::class => [
            QueueNotificationDispatch::class,
        ],
    ];
}
