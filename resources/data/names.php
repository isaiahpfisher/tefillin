<?php

/**
 * Different names for the same person or place, which Meaning mode accepts for
 * each other (§5.3). Mostly the KJV's spellings and what newer translations
 * use. Lowercase, with the usual modern form last.
 *
 * Only add names that always mean the same one. Names for God and Jesus depend
 * on where they are, so they're in App\Grading\Meaning\SameNames instead. Saul
 * isn't here, as it's also the king's name.
 *
 * @return list<list<string>>
 */
return [
    ['cephas', 'peter'],
    ['elias', 'elijah'],
    ['eliseus', 'elisha'],
    ['esaias', 'isaiah'],
    ['jeremias', 'jeremy', 'jeremiah'],
    ['jonas', 'jonah'],
    ['judaea', 'judea'],
    ['lucas', 'luke'],
    ['marcus', 'mark'],
    ['noe', 'noah'],
    ['osee', 'hosea'],
    ['sina', 'sinai'],
    ['silvanus', 'silas'],
    ['timotheus', 'timothy'],
];
