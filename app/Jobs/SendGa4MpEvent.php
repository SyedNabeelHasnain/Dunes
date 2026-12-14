<?php

namespace App\Jobs;

use App\Services\Analytics\Ga4MeasurementProtocolService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SendGa4MpEvent implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $timeout = 20;

    public array $backoff = [15, 60];

    public function __construct(
        protected string $clientId,
        protected string $eventName,
        protected array $params = [],
        protected ?string $eventId = null,
        protected bool $analyticsConsented = true,
    ) {}

    public function handle(): void
    {
        app(Ga4MeasurementProtocolService::class)->sendEvent(
            $this->clientId,
            $this->eventName,
            $this->params,
            $this->analyticsConsented,
            $this->eventId
        );
    }
}
