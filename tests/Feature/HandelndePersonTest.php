<?php

use Illuminate\Auth\GenericUser;
use Peppermint\Calendar\Mcp\Concerns\FindetHandelndePerson;

/*
| Wer ruft an, wenn AI Brain ein Werkzeug dieses Pakets aufruft (pm Bug #1350)?
|
| Die Middleware der Bruecke im Produkt hat die Person zu diesem Zeitpunkt
| schon aufgeloest und angemeldet — mit der Regel DES PRODUKTS, die auch eine
| abweichende AI-Brain-Adresse kennt. Bis hierher fragte der Zug danach noch
| einmal ueber `users.email` nach der Adresse, mit der die Bruecke auftritt.
| Bei einer verbundenen Person ist das die Adresse DORT; hier hat sie eine
| andere. Ergebnis: keine Person, „No acting person", bei jeder Minutenzahl.
|
| Die Bruecke ist in dieser Suite absichtlich nicht installiert (Regel 7).
| Deshalb steht sie hier als Klasse, die den Zug nutzt und die beiden Stellen
| ueberschreibt, an denen er sie fragt.
*/

function handelndeMitBruecke(?string $adresseDort): object
{
    return new class($adresseDort)
    {
        use FindetHandelndePerson;

        public function __construct(private readonly ?string $adresseDort) {}

        public function wer(): mixed
        {
            return $this->handelnde();
        }

        private function brueckeEingerichtet(): bool
        {
            return true;
        }

        protected function adresseDerBruecke(): ?string
        {
            return $this->adresseDort;
        }
    };
}

it('nimmt die angemeldete Person, auch wenn die Bruecke mit einer anderen Adresse auftritt', function (): void {
    $chris = new GenericUser(['id' => 7, 'email' => 'chris@manager.test']);
    $this->actingAs($chris);

    expect(handelndeMitBruecke('chris@brain.test')->wer())->toBe($chris);
});

it('hat ohne Anmeldung und ohne Adresse niemanden', function (): void {
    expect(handelndeMitBruecke(null)->wer())->toBeNull();
});
