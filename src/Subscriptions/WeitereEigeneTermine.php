<?php

namespace Peppermint\Calendar\Subscriptions;

use DateTimeInterface;

/**
 * Eigene Termine, die nicht in `calendar.event_model` dieses Systems liegen.
 *
 * Die Doppelungsregel in {@see SubscribedEventReminders} vergleicht einen
 * Abo-Termin mit den eigenen Terminen derselben Person. „Eigen" hiess bisher:
 * in der Termin-Tabelle DIESES Systems. In AI Brain reicht das nicht. Dort
 * liegen die Abos, die internen Besprechungen aber im Manager — und eine
 * Manager-Besprechung kommt per Einladung ins Outlook der Teilnehmer und damit
 * ins Abo. Der Manager erinnert selbst an sie (seit 09.12.2026); ohne diesen
 * Haken kaeme in AI Brain eine zweite Erinnerung dazu.
 *
 * Ein Produkt bindet eine Umsetzung im Container und reicht die kommenden
 * Termine herein, die es anderswo als eigene kennt (etwa aus der
 * Manager-Quelle der `EventSourceRegistry`). Ohne Bindung bleibt die Regel,
 * wie sie war.
 *
 * Gefragt wird einmal je Lauf. Wirft die Umsetzung, bricht der Lauf ab und
 * die vorhandenen Erinnerungen bleiben, wie sie sind; liefert sie nichts,
 * laeuft er ohne die fremden Termine. Was davon richtig ist, wenn die andere
 * Seite nicht antwortet, entscheidet das Produkt.
 */
interface WeitereEigeneTermine
{
    /**
     * Die kommenden Termine, je mit allen beteiligten Personen (Eigner und
     * Teilnehmer, als Nutzerkennung DIESES Systems).
     *
     * @return iterable<array{personen: array<int, int|string>, title: string, starts_at: DateTimeInterface, uid?: string|null}>
     */
    public function kommende(): iterable;
}
