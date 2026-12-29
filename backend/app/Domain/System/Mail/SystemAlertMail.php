<?php

namespace App\Domain\System\Mail;

use App\Domain\System\Services\SettingsRepository;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Aviso del monitoreo del servidor. Se envía al instante (sin cola): si la cola está
 * detenida, el aviso igual debe salir.
 */
class SystemAlertMail extends Mailable
{
    use Queueable;

    /** @param  list<array{key: string, label: string, detail: string, color: string}>  $problems */
    public function __construct(public array $problems) {}

    public function envelope(): Envelope
    {
        $store = app(SettingsRepository::class)->get('business', 'store_name', config('app.name'));
        $count = count($this->problems);

        return new Envelope(subject: "Aviso del servidor de {$store}: ".($count === 1 ? $this->problems[0]['label'] : "{$count} problemas"));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.system.alert', with: [
            'problems' => $this->problems,
            'store' => app(SettingsRepository::class)->get('business', 'store_name', config('app.name')),
            'panel' => url('/admin'),
        ]);
    }
}
