<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** OB-17 (Varad, 25 Dec 2026): "Your induction checklist is signed by the academy", in the learner's language. */
final class InductionReady extends Notification implements ShouldQueue
{
    use Queueable;

    public const T = [
        'en' => ['subject' => 'Your induction checklist is ready', 'hello' => 'Hi :name,', 'body' => ':academy countersigned your induction checklist for :programme. It is ready in My documents, with its number and QR code.', 'button' => 'Open My documents'],
        'af' => ['subject' => 'Jou induksie-kontrolelys is gereed', 'hello' => 'Hallo :name,', 'body' => ':academy het jou induksie-kontrolelys vir :programme mede-onderteken. Dit is gereed in My dokumente, met sy nommer en QR-kode.', 'button' => 'Maak My dokumente oop'],
        'zu' => ['subject' => 'Uhlu lwakho lokungeniswa selulungile', 'hello' => 'Sawubona :name,', 'body' => 'I-:academy isayine uhlu lwakho lokungeniswa lwe-:programme. Selulungile ku-My documents, nenombolo yalo nekhodi ye-QR.', 'button' => 'Vula ama-documents ami'],
        'xh' => ['subject' => 'Uluhlu lwakho lokungeniswa selulungile', 'hello' => 'Molo :name,', 'body' => 'I-:academy isayine uluhlu lwakho lokungeniswa lwe-:programme. Selulungile kwi-My documents, nenombolo yalo nekhowudi ye-QR.', 'button' => 'Vula amaxwebhu am'],
    ];

    public function __construct(public readonly string $academy, public readonly string $firstName, public readonly string $programme, public readonly string $url, public readonly string $lang) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $t = self::T[$this->lang] ?? self::T['en'];
        $r = fn (string $s): string => strtr($s, [':name' => $this->firstName, ':academy' => $this->academy, ':programme' => $this->programme]);

        return (new MailMessage)->subject($t['subject'])->greeting($r($t['hello']))->line($r($t['body']))->action($t['button'], $this->url);
    }
}
