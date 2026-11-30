<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class PdfCacheActualizadoEvent implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public string $accion;
    public array $datos;
    public string $timestamp;

    public function __construct(string $accion, array $datos = [])
    {
        $this->accion = $accion;
        $this->datos = $datos;
        $this->timestamp = now()->format('Y-m-d H:i:s');
    }

    public function broadcastOn(): array
    {
        return [
            new Channel('monitoreo-cache-pdfs'),
        ];
    }

    public function broadcastAs(): string
    {
        return 'cache.actualizado';
    }
}
