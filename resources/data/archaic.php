<?php

/**
 * Archaic English modernized before Meaning mode compares a clause with what
 * was said (§5.3), so "thou knowest" and "you know" read alike. Applied to
 * both sides, after lowercasing and stripping punctuation.
 *
 * - words: replaced outright. Checked before the ending rules, so irregular
 *   verbs belong here.
 * - phrases: replaced after the words and endings, for modern words with an
 *   archaic sense.
 * - eth / est: the ending rules (giveth → gives, thou knowest → you know) skip
 *   these words, which only look like archaic verbs.
 *
 * Lowercase, no apostrophes. Add words freely; a replacement may be several
 * words ("an hungred" is two words and stays two).
 *
 * @return array{words: array<string, string>, phrases: array<string, string>, eth: list<string>, est: list<string>}
 */
return [
    'words' => [
        // Pronouns.
        'thou' => 'you',
        'thee' => 'you',
        'ye' => 'you',
        'thy' => 'your',
        'thine' => 'your',
        'thyself' => 'yourself',

        // Verbs that the ending rules can't work out.
        'art' => 'are',
        'wast' => 'were',
        'wert' => 'were',
        'hath' => 'has',
        'hast' => 'have',
        'hadst' => 'had',
        'doth' => 'does',
        'dost' => 'do',
        'didst' => 'did',
        'shalt' => 'shall',
        'wilt' => 'will',
        'canst' => 'can',
        'couldst' => 'could',
        'wouldst' => 'would',
        'shouldst' => 'should',
        'mayest' => 'may',
        'mightest' => 'might',
        'saith' => 'says',
        'sayeth' => 'says',
        'spake' => 'spoke',
        'gat' => 'got',
        'brake' => 'broke',
        'clave' => 'clung',
        'shew' => 'show',
        'shewed' => 'showed',
        'sheweth' => 'shows',
        'shewn' => 'shown',
        'knoweth' => 'knows',
        'goeth' => 'goes',
        'doeth' => 'does',
        'seeth' => 'sees',
        'fleeth' => 'flees',
        'lieth' => 'lies',
        'dieth' => 'dies',
        'believeth' => 'believes',
        'receiveth' => 'receives',
        'leadeth' => 'leads',
        'restoreth' => 'restores',
        'maketh' => 'makes',
        'taketh' => 'takes',
        'cometh' => 'comes',
        'giveth' => 'gives',
        'loveth' => 'loves',
        'liveth' => 'lives',
        'abideth' => 'abides',
        'answereth' => 'answers',
        'openeth' => 'opens',
        'hearkeneth' => 'listens',
        'hearken' => 'listen',
        'hearkened' => 'listened',

        // Other words.
        'unto' => 'to',
        'yea' => 'yes',
        'nay' => 'no',
        'naught' => 'nothing',
        'nought' => 'nothing',
        'aught' => 'anything',
        'verily' => 'truly',
        'whosoever' => 'whoever',
        'whatsoever' => 'whatever',
        'whomsoever' => 'whomever',
        'hither' => 'here',
        'thither' => 'there',
        'whither' => 'where',
        'whithersoever' => 'wherever',
        'ere' => 'before',
        'oft' => 'often',
        'amongst' => 'among',
        'brethren' => 'brothers',
        'hungred' => 'hungry',
        'wherefore' => 'why',
        'lo' => 'look',
        'peradventure' => 'perhaps',
    ],

    // Phrases whose words are modern but whose meaning isn't: in the KJV, to
    // "want" is to lack. Matched on the modernized words above, so "shalt not
    // want" is already "shall not want"; the longest phrase wins.
    'phrases' => [
        'shall not want' => 'shall not lack',
        'shall not be in want' => 'shall not lack',
        'wants nothing' => 'lacks nothing',
        'want nothing' => 'lack nothing',
        'no want' => 'no lack',
    ],

    // Words ending in -eth that aren't archaic verbs.
    'eth' => [
        'beth', 'seth', 'heth', 'teeth', 'japheth', 'nazareth', 'elisabeth', 'elizabeth', 'ashtoreth',
        'shibboleth', 'kenneth', 'gareth', 'meth', 'peth', 'jether', 'zereth', 'jabneth', 'tahpeneth',
    ],

    // Words ending in -est that aren't archaic verbs. The rule only applies
    // after "thou", so superlatives ("greatest") are already safe.
    'est' => [
        'best', 'rest', 'test', 'west', 'nest', 'chest', 'guest', 'jest', 'lest', 'zest', 'pest', 'vest',
        'honest', 'earnest', 'forest', 'interest', 'priest', 'harvest', 'request', 'manifest', 'modest',
        'protest', 'conquest', 'behest', 'arrest', 'unrest', 'suggest', 'digest', 'invest', 'quest', 'contest',
    ],
];
