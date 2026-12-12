<?php

use Peppermint\Calendar\Subscriptions\Models\CalendarSubscription;
use Peppermint\Calendar\Subscriptions\SubscribedEventReminders;
use Peppermint\Calendar\Subscriptions\WeitereEigeneTermine;
use Peppermint\Reminders\Abgleich\Abgleich;
use Peppermint\Reminders\Models\Reminder;

/*
| Die Doppelungsregel ueber Produktgrenzen (vw-paket, 12.12.2026, Bug #1081).
|
| In AI Brain liegen die Abos, die internen Besprechungen aber im Manager. Eine
| Manager-Besprechung mit Chris kommt per Einladung in sein Outlook und damit
| ins Abo. Die Regel kannte nur `calendar.event_model` des eigenen Systems und
| haette in AI Brain zu jeder Manager-Besprechung eine zweite Erinnerung
| angelegt — der Manager erinnert seit dem 09.12. selbst.
|
| Ein Produkt reicht deshalb die Termine herein, die es anderswo als eigene
| kennt. Ohne Bindung bleibt die Regel, wie sie war.
*/

beforeEach(function () {
    config()->set('calendar.reminders.enabled', true);
    config()->set('calendar.reminders.lead_minutes', 15);
    config()->set('app.timezone', 'Europe/Berlin');
    date_default_timezone_set('Europe/Berlin');

    $this->start = now()->addDay()->setTime(9, 0);
});

function weitereTermine(array $termine): WeitereEigeneTermine
{
    return new class($termine) implements WeitereEigeneTermine
    {
        public int $abfragen = 0;

        public function __construct(private readonly array $termine) {}

        public function kommende(): iterable
        {
            $this->abfragen++;

            return $this->termine;
        }
    };
}

function weiteresAbo(int $person): CalendarSubscription
{
    return CalendarSubscription::create([
        'user_id' => $person,
        'name' => 'Outlook',
        'url' => 'https://outlook.example.test/feed.ics',
        'is_active' => true,
    ]);
}

function weitererAboTermin(CalendarSubscription $abo, array $felder): object
{
    return $abo->events()->create(array_merge([
        'uid' => 'u-'.uniqid(),
        'source_uid' => 'q-'.uniqid(),
        'title' => 'Jour Fixe',
        'start_datetime' => now()->addDay()->setTime(9, 0),
        'end_datetime' => now()->addDay()->setTime(10, 0),
        'all_day' => false,
    ], $felder));
}

function weitererAbgleich(): array
{
    return (new Abgleich(app(SubscribedEventReminders::class)))->fahren();
}

it('erinnert NICHT, wenn ein hereingereichter Termin derselben Person gleich heisst und gleich beginnt', function () {
    app()->instance(WeitereEigeneTermine::class, weitereTermine([
        ['personen' => [7, 9], 'title' => 'Jour Fixe', 'starts_at' => $this->start],
    ]));

    weitererAboTermin(weiteresAbo(7), ['title' => 'Zugesagt: Jour Fixe', 'start_datetime' => $this->start->copy()->addSeconds(30)]);

    expect(weitererAbgleich()['angelegt'])->toBe(0);
    expect(Reminder::count())->toBe(0);
});

it('erinnert NICHT bei gleicher Quell-Kennung eines hereingereichten Termins', function () {
    app()->instance(WeitereEigeneTermine::class, weitereTermine([
        ['personen' => [7], 'uid' => 'manager-kennung', 'title' => 'Besprechung', 'starts_at' => $this->start],
    ]));

    weitererAboTermin(weiteresAbo(7), [
        'source_uid' => 'manager-kennung',
        'title' => 'Ganz anders geschrieben',
        'start_datetime' => $this->start->copy()->addHours(3),
    ]);

    expect(weitererAbgleich()['angelegt'])->toBe(0);
});

it('erinnert trotzdem, wenn der hereingereichte Termin einem ANDEREN Menschen gehoert', function () {
    app()->instance(WeitereEigeneTermine::class, weitereTermine([
        ['personen' => [9], 'title' => 'Jour Fixe', 'starts_at' => $this->start],
    ]));

    weitererAboTermin(weiteresAbo(7), ['title' => 'Jour Fixe', 'start_datetime' => $this->start]);

    expect(weitererAbgleich()['angelegt'])->toBe(1);
});

it('erinnert trotzdem, wenn der Start mehr als eine Minute auseinanderliegt', function () {
    app()->instance(WeitereEigeneTermine::class, weitereTermine([
        ['personen' => [7], 'title' => 'Jour Fixe', 'starts_at' => $this->start],
    ]));

    weitererAboTermin(weiteresAbo(7), ['title' => 'Jour Fixe', 'start_datetime' => $this->start->copy()->addMinutes(5)]);

    expect(weitererAbgleich()['angelegt'])->toBe(1);
});

it('fragt die hereingereichten Termine einmal je Lauf, nicht je Abo-Termin', function () {
    $quelle = weitereTermine([['personen' => [9], 'title' => 'Anderes', 'starts_at' => $this->start]]);
    app()->instance(WeitereEigeneTermine::class, $quelle);

    $abo = weiteresAbo(7);
    weitererAboTermin($abo, ['title' => 'Eins']);
    weitererAboTermin($abo, ['title' => 'Zwei']);
    weitererAboTermin($abo, ['title' => 'Drei']);

    expect(weitererAbgleich()['angelegt'])->toBe(3);
    expect($quelle->abfragen)->toBe(1);
});

it('verhaelt sich ohne Bindung wie bisher', function () {
    weitererAboTermin(weiteresAbo(7), ['title' => 'Jour Fixe', 'start_datetime' => $this->start]);

    expect(app()->bound(WeitereEigeneTermine::class))->toBeFalse();
    expect(weitererAbgleich()['angelegt'])->toBe(1);
});
