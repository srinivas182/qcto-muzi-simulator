<?php

declare(strict_types=1);

namespace App\Learning;

use App\Audit\AuditLogger;
use App\Mail\MailBrand;
use App\Messaging\TextMessages;
use App\Models\Enrolment;
use App\Models\Learner;
use App\Models\LearnerMessage;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\InductionReady;
use App\Tenancy\DomainService;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * OB-17 (Varad, 25 Dec 2026): news for the learner reaches them in three ways: the bell on their home (a message in
 * their inbox), an SMS or WhatsApp, and an email, in their language. Only the first name, the academy, the programme
 * and a link are sent.
 */
final class LearnerNotices
{
    public const BELL = [
        'phone_approved' => ['en' => 'Your check-in phone is approved. At class, scan the code on the screen to check in.', 'af' => 'Jou inmeldfoon is goedgekeur. Skandeer in die klas die kode op die skerm om in te meld.', 'zu' => 'Ifoni yakho yokungena igunyaziwe. Ekilasini, skena ikhodi esesikrinini ukuze ungene.', 'xh' => 'Ifowuni yakho yokungena iphunyeziwe. Eklasini, skena ikhowudi esesikrinini ukuze ungene.'],
        'practical_recorded' => ['en' => 'Your facilitator recorded your practical work in class. See it in Attendance → Practical work, and reply if something is not right.', 'af' => 'Jou fasiliteerder het jou praktiese werk in die klas aangeteken. Sien dit by Bywoning → Praktiese werk, en antwoord as iets nie reg is nie.', 'zu' => 'Umqeqeshi wakho uqophe umsebenzi wakho osebenzayo ekilasini. Ubone ku-Attendance → Practical work, uphendule uma kukhona okungalungile.', 'xh' => 'Umfasiliteyitha wakho urekhode umsebenzi wakho wezandla eklasini. Ubone kwi-Attendance → Practical work, uphendule ukuba kukho into engalunganga.'],
        'practical_reply' => ['en' => 'Your facilitator answered you about your practical work. See it in Attendance → Practical work.', 'af' => 'Jou fasiliteerder het jou geantwoord oor jou praktiese werk. Sien dit by Bywoning → Praktiese werk.', 'zu' => 'Umqeqeshi wakho ukuphendulile mayelana nomsebenzi wakho osebenzayo. Ubone ku-Attendance → Practical work.', 'xh' => 'Umfasiliteyitha wakho ukuphendulile malunga nomsebenzi wakho wezandla. Ubone kwi-Attendance → Practical work.'],
        'practice_sent' => ['en' => 'Practise what you did in class: "{title}" is waiting for you in Attendance → Practical work.', 'af' => 'Oefen wat jy in die klas gedoen het: "{title}" wag vir jou by Bywoning → Praktiese werk.', 'zu' => 'Zijwayeze okwenzile ekilasini: "{title}" ikulindile ku-Attendance → Practical work.', 'xh' => 'Ziqhelise into oyenzileyo eklasini: "{title}" ikulindile kwi-Attendance → Practical work.'],
        'workplace_placed' => ['en' => 'You are placed at {employer} with {mentor} as your mentor. Each workday, check in in your workplace logbook: Courses → your course → Assessments → Workplace logbook.', 'af' => 'Jy is geplaas by {employer} met {mentor} as jou mentor. Meld elke werksdag aan in jou werkplek-logboek: Kursusse → jou kursus → Assesserings → Werkplek-logboek.', 'zu' => 'Ubekwe e-{employer} no-{mentor} njengomeluleki wakho. Usuku ngalunye lomsebenzi, ngena ku-logbook yakho yasemsebenzini: Courses → isifundo sakho → Assessments → Workplace logbook.', 'xh' => 'Ubekwe e-{employer} no-{mentor} njengomcebisi wakho. Mihla le yomsebenzi, ngena kwi-logbook yakho yomsebenzi: Courses → ikhosi yakho → Assessments → Workplace logbook.'],
        // Varad, 30 Dec 2026: the learner hears when the mentor asks about a workday, or confirms only some tasks.
        'workplace_queried' => ['en' => 'Your mentor asked about your workday of {day}: "{note}". Open your Workplace logbook, tap Fix this day and send it again.', 'af' => 'Jou mentor het gevra oor jou werksdag van {day}: "{note}". Maak jou Werkplek-logboek oop, tik Maak hierdie dag reg en stuur dit weer.', 'zu' => 'Umeluleki wakho ubuze ngosuku lwakho lomsebenzi lwe-{day}: "{note}". Vula i-Workplace logbook yakho, uthinte Lungisa lolu suku bese uyaluthumela futhi.', 'xh' => 'Umcebisi wakho ubuze ngosuku lwakho lomsebenzi lwe-{day}: "{note}". Vula i-Workplace logbook yakho, ucofe Lungisa olu suku uze ulithumele kwakhona.'],
        'workplace_part_confirmed' => ['en' => 'Your mentor confirmed your workday of {day}, but not every task you listed: "{note}". See it in your Workplace logbook.', 'af' => 'Jou mentor het jou werksdag van {day} bevestig, maar nie elke taak wat jy gelys het nie: "{note}". Sien dit in jou Werkplek-logboek.', 'zu' => 'Umeluleki wakho uqinisekise usuku lwakho lomsebenzi lwe-{day}, kodwa hhayi yonke imisebenzi oyibhalile: "{note}". Kubone ku-Workplace logbook yakho.', 'xh' => 'Umcebisi wakho uqinisekise usuku lwakho lomsebenzi lwe-{day}, kodwa ayingayo yonke imisebenzi oyidwelisileyo: "{note}". Kubone kwi-Workplace logbook yakho.'],
        'induction_ready' => ['en' => 'Your induction checklist is countersigned and ready in My documents.', 'af' => 'Jou induksie-kontrolelys is mede-onderteken en gereed in My dokumente.', 'zu' => 'Uhlu lwakho lokungeniswa lusayiniwe futhi selulungile ku-My documents.', 'xh' => 'Uluhlu lwakho lokungeniswa lusayiniwe kwaye selulungile kwi-My documents.'],
    ];

    private const TEXT = [
        'en' => '{academy}: Hi {name}, your induction checklist is signed by the academy and ready in My documents: {url}',
        'af' => '{academy}: Hallo {name}, jou induksie-kontrolelys is deur die akademie onderteken en gereed in My dokumente: {url}',
        'zu' => '{academy}: Sawubona {name}, uhlu lwakho lokungeniswa lusayinwe yi-akhademi futhi selulungile: {url}',
        'xh' => '{academy}: Molo {name}, uluhlu lwakho lokungeniswa lusayinwe yiakhademi kwaye selulungile: {url}',
    ];

    public function __construct(private readonly TextMessages $messages, private readonly AuditLogger $audit) {}

    public static function locale(Learner $learner): string
    {
        $user = $learner->user;

        return $user instanceof User && in_array($user->locale, ['zu', 'xh', 'af'], true) ? $user->locale : 'en';
    }

    /** A message in the learner's inbox (the bell), from the staff member who did it. */
    /** @param array<string, string> $vars words put into the message (e.g. a simulator's title) */
    public static function bell(Enrolment $enrolment, string $kind, ?User $from, array $vars = []): void
    {
        $learner = $enrolment->learner;
        $body = self::BELL[$kind][self::locale($learner)] ?? self::BELL[$kind]['en'];
        foreach ($vars as $k => $v) {
            $body = str_replace('{'.$k.'}', mb_substr($v, 0, 120), $body);
        }
        LearnerMessage::query()->create(['enrolment_id' => $enrolment->id, 'from_user_id' => $from?->id, 'body' => $body, 'kind' => $kind]);
    }

    /** The academy countersigned the induction checklist. */
    public function inductionReady(Tenant $tenant, Enrolment $enrolment, User $by): void
    {
        $enrolment->loadMissing(['learner.user', 'programme']);
        $learner = $enrolment->learner;
        $locale = self::locale($learner);
        $first = strtok($learner->first_names, ' ') ?: $learner->first_names;
        $url = 'https://'.DomainService::primaryHost($tenant).'/learn/documents';
        $sent = ['bell'];
        self::bell($enrolment, 'induction_ready', $by);
        if ($learner->phone !== null) {
            try {
                $sent[] = $this->messages->send($learner->phone, strtr(self::TEXT[$locale], ['{academy}' => $tenant->name, '{name}' => $first, '{url}' => $url]), $locale);
            } catch (Throwable $e) {
                report($e);
            }
        }
        $email = $learner->email ?? $learner->user?->email;
        if ($email !== null && $email !== '') {
            try {
                MailBrand::as($tenant, fn () => Notification::route('mail', $email)->notify(new InductionReady($tenant->name, $first, $enrolment->programme->title, $url, $locale)));
                $sent[] = 'email';
            } catch (Throwable $e) {
                report($e);
            }
        }
        $this->audit->record('induction.ready_notice', $enrolment, null, ['sent' => $sent], $by);
    }
}
