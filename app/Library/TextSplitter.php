<?php

namespace App\Library;

/**
 * Proposes how to divide pasted text into units (§4.5). The user reviews and
 * edits the result, so this favors a sensible guess over a perfect one.
 *
 * Markdown headings start sections. Within a section the first pattern that
 * fits wins: `Q.` / `A.` pairs, then list items, then blank-line paragraphs.
 */
class TextSplitter
{
    private const HEADING = '/^\s{0,3}(#{1,6})\s+(.+?)\s*#*\s*$/';

    private const QUESTION = '/^Q(?:uestion)?(?:\s*\.?\s*\d+)?\s*[.:)]\s*(.*)$/i';

    private const ANSWER = '/^A(?:nswer)?(?:\s*\.?\s*\d+)?\s*[.:)]\s*(.*)$/i';

    private const LIST_ITEM = '/^(?:\d+[.)]|[-*+])\s+(.*)$/';

    /**
     * @return array{title: string|null, sections: list<array{title: string|null, units: list<array{prompt: string|null, recitation_text: string}>}>}
     */
    public function split(string $text): array
    {
        $text = preg_replace('/^\x{FEFF}/u', '', $text) ?? $text;
        $lines = preg_split('/\R/u', $text) ?: [];

        [$title, $groups] = $this->sections($lines);
        $sections = [];

        foreach ($groups as $group) {
            $units = $this->units($group['lines']);

            if ($units !== []) {
                $sections[] = ['title' => $group['title'], 'units' => $units];
            }
        }

        return ['title' => $title, 'sections' => $sections];
    }

    /**
     * A single top-level heading names the document; other headings start sections.
     *
     * @param  list<string>  $lines
     * @return array{string|null, list<array{title: string|null, lines: list<string>}>}
     */
    private function sections(array $lines): array
    {
        $title = null;
        $groups = [];
        $heading = null;
        $body = [];
        $topLevel = count(preg_grep('/^\s{0,3}#\s+\S/', $lines) ?: []);

        foreach ($lines as $line) {
            if (preg_match(self::HEADING, $line, $match) !== 1) {
                $body[] = $line;

                continue;
            }

            if ($match[1] === '#' && $topLevel === 1) {
                $title = $this->clean($match[2]);

                continue;
            }

            $groups[] = ['title' => $heading, 'lines' => $body];
            $heading = $this->clean($match[2]);
            $body = [];
        }

        $groups[] = ['title' => $heading, 'lines' => $body];

        return [$title, $groups];
    }

    /**
     * @param  list<string>  $lines
     * @return list<array{prompt: string|null, recitation_text: string}>
     */
    private function units(array $lines): array
    {
        $lines = array_map($this->clean(...), $lines);

        if (preg_grep(self::QUESTION, $lines) && preg_grep(self::ANSWER, $lines)) {
            return $this->questionsAndAnswers($lines);
        }

        if (count(preg_grep(self::LIST_ITEM, $lines) ?: []) >= 2) {
            return $this->listItems($lines);
        }

        return $this->paragraphs($lines);
    }

    /**
     * @param  list<string>  $lines
     * @return list<array{prompt: string|null, recitation_text: string}>
     */
    private function questionsAndAnswers(array $lines): array
    {
        $units = [];
        $prompt = null;
        $answer = [];
        $inQuestion = false;

        foreach ($lines as $line) {
            if (preg_match(self::QUESTION, $line, $match) === 1) {
                array_push($units, ...$this->pair($prompt, $answer));
                $prompt = $match[1];
                $answer = [];
                $inQuestion = true;
            } elseif (preg_match(self::ANSWER, $line, $match) === 1) {
                $answer[] = $match[1];
                $inQuestion = false;
            } elseif ($line !== '' && $inQuestion) {
                $prompt = trim("{$prompt} {$line}");
            } elseif ($line !== '') {
                $answer[] = $line;
            }
        }

        array_push($units, ...$this->pair($prompt, $answer));

        return $units;
    }

    /**
     * @param  list<string>  $answer
     * @return list<array{prompt: string|null, recitation_text: string}>
     */
    private function pair(?string $prompt, array $answer): array
    {
        return $prompt === null && $answer === []
            ? []
            : [['prompt' => $prompt, 'recitation_text' => implode(' ', $answer)]];
    }

    /**
     * Text before the first item is its own unit, and wrapped lines stay with their item.
     *
     * @param  list<string>  $lines
     * @return list<array{prompt: string|null, recitation_text: string}>
     */
    private function listItems(array $lines): array
    {
        $items = [];
        $current = [];

        foreach ($lines as $line) {
            if (preg_match(self::LIST_ITEM, $line, $match) === 1) {
                $items[] = $current;
                $current = [$match[1]];
            } elseif ($line !== '') {
                $current[] = $line;
            }
        }

        $items[] = $current;

        return $this->toUnits($items);
    }

    /**
     * @param  list<string>  $lines
     * @return list<array{prompt: string|null, recitation_text: string}>
     */
    private function paragraphs(array $lines): array
    {
        $paragraphs = [];
        $current = [];

        foreach ($lines as $line) {
            if ($line === '') {
                $paragraphs[] = $current;
                $current = [];
            } else {
                $current[] = $line;
            }
        }

        $paragraphs[] = $current;

        return $this->toUnits($paragraphs);
    }

    /**
     * @param  list<list<string>>  $groups
     * @return list<array{prompt: string|null, recitation_text: string}>
     */
    private function toUnits(array $groups): array
    {
        $units = [];

        foreach ($groups as $group) {
            if ($group !== []) {
                $units[] = ['prompt' => null, 'recitation_text' => implode(' ', $group)];
            }
        }

        return $units;
    }

    /**
     * Remove Markdown emphasis and quote markers, which aren't part of what's said.
     */
    private function clean(string $line): string
    {
        $line = preg_replace('/^\s*>\s?/', '', $line) ?? $line;
        $line = preg_replace('/(\*\*|__)/', '', $line) ?? $line;
        $line = preg_replace('/(?<![\w*])\*(?=\S)(.+?)(?<=\S)\*(?![\w*])/', '$1', $line) ?? $line;
        $line = preg_replace('/\s+/u', ' ', $line) ?? $line;

        return trim($line);
    }
}
