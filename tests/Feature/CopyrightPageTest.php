<?php

use Inertia\Testing\AssertableInertia as Assert;

// Crossway asks for its notice on a copyright page (spec §4.3).
test('anyone can read the copyright page', function () {
    $this->get(route('copyright'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('copyright'));
});

test('the copyright page has Crossway’s full notice', function () {
    $page = file_get_contents(resource_path('js/pages/copyright.tsx'));
    $text = preg_replace('/\s+/', ' ', strip_tags((string) $page));

    expect($text)
        ->toContain('Scripture quotations marked “ESV” are from the ESV® Bible (The Holy Bible, English Standard Version®), © 2001 by Crossway, a publishing ministry of Good News Publishers. Used by permission. All rights reserved.')
        ->toContain('The ESV text may not be quoted in any publication made available to the public by a Creative Commons license. The ESV may not be translated into any other language.')
        ->toContain('Users may not copy or download more than 500 verses of the ESV Bible or more than one half of any book of the ESV Bible.');
});
