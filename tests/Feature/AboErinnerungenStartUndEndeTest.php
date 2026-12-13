<?php

use Peppermint\Calendar\Subscriptions\Models\CalendarSubscription;
use Peppermint\Calendar\Subscriptions\SubscribedEventReminders;
use Peppermint\Calendar\Subscriptions\WeitereEigeneTermine;
use Peppermint\Reminders\Abgleich\Abgleich;

/*
| Doppelungsregel über Start UND Ende, ohne Titel (vw-luecken, 13.12.2026, Bug #1081).
|
| In AI Brain kommt eine Manager-Besprechung nicht per Einladung ins Outlook:
| Der Manager mailt ICS nur an externe Gäste. Steht dieselbe Besprechung auch
| im Outlook, dann weil sie dort eigens angelegt oder von drüben eingeladen
| wurde, oft unter anderem Titel. Keine Kennung überlebt diesen Weg.
|
| Gemessen in Produktion (120 Tage, 2 Personen): 31 Abo-Termine beginnen zur
| selben Minute wie ein Manager-Termin derselben Person, aber mit anderem Titel.
| 13 davon enden auch zur selben Minute, 18 haben eine andere Dauer. Ein
| Vergleich nur über den Start hätte die 18 mit geschluckt. Deshalb Start UND
| Ende, und nur für hereingereichte Termine, die ihr Ende mitbringen. Ohne
| `ends_at` bleibt die Regel, wie sie war.
*/

beforeEach(function () {
    config()->set('calendar.reminders.enabled', true);
    config()->set('calendar.reminders.lead_minutes', 15);
    config()->set('app.timezone', 'Europe/Berlin');
    date_default_timezone_set('Europe/Berlin');

    $this->start = now()->addDay()->setTime(9, 0);
    $this->ende = now()->addDay()->setTime(10, 0);
});

function spanneTermine(array $termine): WeitereEigeneTermine
{
    return new class($termine) implements WeitereEigeneTermine
    {
        public function __construct(private readonly array $termine) {}

        public function kommende(): iterable
        {
            return $this->termine;
        }
    };
}

function spanneAboTermin(int $person, array $felder): object
{
    $abo = CalendarSubscription::create([
        'user_id' => $person,
        'name' => 'Outlook',
        'url' => 'https://outlook.example.test/feed.ics',
        'is_active' => true,
    ]);

    return $abo->events()->create(array_merge([
        'uid' => 'u-'.uniqid(),
        'source_uid' => 'q-'.uniqid(),
        'title' => 'Telko Kunde',
        'start_datetime' => now()->addDay()->setTime(9, 0),
        'end_datetime' => now()->addDay()->setTime(10, 0),
        'all_day' => false,
    ], $felder));
}

function spanneAbgleich(): int
{
    return (new Abgleich(app(SubscribedEventReminders::class)))->fahren()['angelegt'];
}

it('erinnert NICHT, wenn ein hereingereichter Termin derselben Person zur selben Minute beginnt und endet, auch mit anderem Titel', function () {
    app()->instance(WeitereEigeneTermine::class, spanneTermine([
        ['personen' => [7], 'title' => 'Abstimmung Projekt', 'starts_at' => $this->start, 'ends_at' => $this->ende],
    ]));

    spanneAboTermin(7, [
        'start_datetime' => $this->start->copy()->addSeconds(40),
        'end_datetime' => $this->ende->copy()->subSeconds(30),
    ]);

    expect(spanneAbgleich())->toBe(0);
});

it('erinnert trotzdem, wenn die Dauer eine andere ist', function () {
    app()->instance(WeitereEigeneTermine::class, spanneTermine([
        ['personen' => [7], 'title' => 'Abstimmung Projekt', 'starts_at' => $this->start, 'ends_at' => $this->ende],
    ]));

    spanneAboTermin(7, ['end_datetime' => $this->start->copy()->addMinutes(30)]);

    expect(spanneAbgleich())->toBe(1);
});

it('erinnert trotzdem, wenn der hereingereichte Termin kein Ende mitbringt', function () {
    app()->instance(WeitereEigeneTermine::class, spanneTermine([
        ['personen' => [7], 'title' => 'Abstimmung Projekt', 'starts_at' => $this->start],
    ]));

    spanneAboTermin(7, []);

    expect(spanneAbgleich())->toBe(1);
});

it('erinnert trotzdem, wenn er einem anderen Menschen gehört', function () {
    app()->instance(WeitereEigeneTermine::class, spanneTermine([
        ['personen' => [9], 'title' => 'Abstimmung Projekt', 'starts_at' => $this->start, 'ends_at' => $this->ende],
    ]));

    spanneAboTermin(7, []);

    expect(spanneAbgleich())->toBe(1);
});

it('vergleicht Ganztagstermine nicht über die Zeit', function () {
    $tag = now()->addDays(2)->startOfDay();

    app()->instance(WeitereEigeneTermine::class, spanneTermine([
        ['personen' => [7], 'title' => 'Urlaub', 'starts_at' => $tag, 'ends_at' => $tag->copy()->endOfDay(), 'all_day' => true],
    ]));

    spanneAboTermin(7, ['title' => 'Geburtstag', 'start_datetime' => $tag, 'end_datetime' => $tag->copy()->endOfDay(), 'all_day' => true]);

    expect(spanneAbgleich())->toBe(1);
});

it('lässt einen hereingereichten Ganztagstermin keinen Abo-Termin über die Zeit schlucken', function () {
    $tag = now()->addDays(2)->startOfDay();

    app()->instance(WeitereEigeneTermine::class, spanneTermine([
        ['personen' => [7], 'title' => 'Urlaub', 'starts_at' => $tag, 'ends_at' => $tag->copy()->endOfDay(), 'all_day' => true],
    ]));

    spanneAboTermin(7, ['start_datetime' => $tag, 'end_datetime' => $tag->copy()->endOfDay()]);

    expect(spanneAbgleich())->toBe(1);
});

it('schluckt von zwei Outlook-Terminen zur selben Minute nur den mit gleichem Ende', function () {
    app()->instance(WeitereEigeneTermine::class, spanneTermine([
        ['personen' => [7], 'title' => 'Abstimmung Projekt', 'starts_at' => $this->start, 'ends_at' => $this->ende],
    ]));

    spanneAboTermin(7, []);
    spanneAboTermin(7, ['title' => 'Etwas anderes', 'end_datetime' => $this->start->copy()->addMinutes(90)]);

    expect(spanneAbgleich())->toBe(1);
});

it('lässt einen Abo-Ganztagstermin nicht über die Zeit schlucken', function () {
    $tag = now()->addDays(2)->startOfDay();

    app()->instance(WeitereEigeneTermine::class, spanneTermine([
        ['personen' => [7], 'title' => 'Messe', 'starts_at' => $tag, 'ends_at' => $tag->copy()->endOfDay()],
    ]));

    spanneAboTermin(7, ['title' => 'Feiertag', 'start_datetime' => $tag, 'end_datetime' => $tag->copy()->endOfDay(), 'all_day' => true]);

    expect(spanneAbgleich())->toBe(1);
});
