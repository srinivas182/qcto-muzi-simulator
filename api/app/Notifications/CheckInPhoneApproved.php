<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** OB-14: "Your check-in phone is approved", in the learner's language. */
final class CheckInPhoneApproved extends Notification implements ShouldQueue
{
    use Queueable;

    private const T = [
        'en' => ['subject' => 'Your check-in phone is approved', 'hello' => 'Hi :name,', 'body' => 'Your facilitator at :academy approved your check-in phone:phone.', 'next' => 'At class, open the check-in page and scan the code on the screen. If you start using another phone, register it and your facilitator approves it again.', 'button' => 'Open check-in'],
        'af' => ['subject' => 'Jou inmeldfoon is goedgekeur', 'hello' => 'Hallo :name,', 'body' => 'Jou fasiliteerder by :academy het jou inmeldfoon:phone goedgekeur.', 'next' => 'Maak in die klas die inmeldblad oop en skandeer die kode op die skerm. As jy \'n ander foon begin gebruik, registreer dit en jou fasiliteerder keur dit weer goed.', 'button' => 'Maak inmelding oop'],
        'zu' => ['subject' => 'Ifoni yakho yokungena igunyaziwe', 'hello' => 'Sawubona :name,', 'body' => 'Umfasiliteyitha wakho e-:academy ugunyaze ifoni yakho yokungena:phone.', 'next' => 'Ekilasini, vula ikhasi lokungena bese uskena ikhodi esesikrinini. Uma uqala ukusebenzisa enye ifoni, yibhalise bese umfasiliteyitha wakho ayigunyaza futhi.', 'button' => 'Vula ukungena'],
        'xh' => ['subject' => 'Ifowuni yakho yokungena iphunyeziwe', 'hello' => 'Molo :name,', 'body' => 'Umfasiliteyitha wakho e-:academy uphumeze ifowuni yakho yokungena:phone.', 'next' => 'Eklasini, vula iphepha lokungena uze uskene ikhowudi esesikrinini. Ukuba uqala ukusebenzisa enye ifowuni, yibhalise kwaye umfasiliteyitha wakho uya kuyiphumeza kwakhona.', 'button' => 'Vula ukungena'],
    ];

    public function __construct(public readonly string $academy, public readonly string $firstName, public readonly ?string $phone, public readonly string $url, public readonly string $lang) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $t = self::T[$this->lang] ?? self::T['en'];
        $r = fn (string $s): string => strtr($s, [':name' => $this->firstName, ':academy' => $this->academy, ':phone' => $this->phone !== null && $this->phone !== '' ? ' ('.$this->phone.')' : '']);

        return (new MailMessage)->subject($r($t['subject']))->greeting($r($t['hello']))->line($r($t['body']))->action($t['button'], $this->url)->line($r($t['next']));
    }
}
