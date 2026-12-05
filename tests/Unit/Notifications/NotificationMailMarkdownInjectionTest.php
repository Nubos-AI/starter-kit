<?php

declare(strict_types=1);

use App\Notifications\Abstracts\EngineNotification;
use Illuminate\Notifications\AnonymousNotifiable;
use Tests\Support\WithoutDatabase;
use Tests\TestCase;

uses(TestCase::class, WithoutDatabase::class);

it('renders link and image markdown a buyer typed into a notification as plain text instead of a clickable link or remote image while the action button keeps its link', function (): void {
    $notification = new class extends EngineNotification
    {
        public function type(): string
        {
            return 'automation';
        }

        /**
         * @return array<string, mixed>
         */
        public function toInbox(mixed $notifiable): array
        {
            return [
                'title' => 'Max [Konto gesperrt](https://attacker.example/title)',
                'body' => 'Max ![](https://attacker.example/px.gif) [Bitte neu anmelden](https://attacker.example/login) paid for the first time.',
                'url' => 'https://app.example/records/1?filter[status]=open',
            ];
        }
    };

    $html = (string) $notification->toMail(new AnonymousNotifiable)->render();

    expect($html)->not->toContain('href="https://attacker.example')
        ->and($html)->not->toContain('src="https://attacker.example')
        ->and($html)->toContain('[Bitte neu anmelden](https://attacker.example/login)')
        ->and($html)->toContain('href="https://app.example/records/1?filter%5Bstatus%5D=open"');
});
