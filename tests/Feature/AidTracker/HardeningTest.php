<?php

use Tests\Feature\AidTracker\AidTestHelpers;

uses(AidTestHelpers::class);

beforeEach(fn () => $this->setUpOrganisation());

it('sends browser protections and keeps signed-in pages out of caches', function () {
    $this->get('/login')->assertHeader('X-Frame-Options', 'DENY')->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Referrer-Policy', 'same-origin');
    $res = $this->actingAs($this->makeUser('project_manager', $this->co))->get('/dashboard');
    expect($res->headers->get('Cache-Control'))->toContain('no-store');
});

it('keeps list pages to a fixed number of queries whatever the number of rows', function () {
    $pm = $this->makeUser('project_manager', $this->co);
    $project = $this->activeProject($this->co);
    $count = function (string $url) use ($pm) {
        $n = 0;
        \Illuminate\Support\Facades\DB::listen(function () use (&$n) {
            $n++;
        });
        $this->actingAs($pm)->get($url)->assertOk();

        return $n;
    };
    foreach (range(1, 3) as $i) {
        $this->makeEligible($project, $this->makeHousehold($this->foA, ['national_id' => '40000000'.$i]));
    }
    $few = $count('/data-quality/duplicates?status=all');
    foreach (range(4, 9) as $i) {
        $this->makeEligible($project, $this->makeHousehold($this->foA, ['national_id' => '40000000'.$i, 'head_name' => 'Amal Test Haddad']));
    }
    app(\App\Modules\DataQuality\Actions\DetectDuplicates::class)->run();
    expect(\App\Modules\DataQuality\Models\DuplicateCandidate::count())->toBeGreaterThan(3)
        ->and($count('/data-quality/duplicates?status=all'))->toBeLessThanOrEqual($few + 6);   // eager loads, not one query per row
});

it('allows only its own scripts, plus the inline route list through a nonce that changes per response', function () {
    $first = $this->get('/login');
    $csp = $first->headers->get('Content-Security-Policy');
    preg_match("/'nonce-([^']+)'/", $csp, $m);
    expect($csp)->toContain("default-src 'self'")->toContain("frame-ancestors 'none'")->toContain("object-src 'none'")
        ->not->toContain("'unsafe-inline' 'nonce")->not->toContain('unsafe-eval')->not->toContain('fonts.bunny.net')
        ->and($m[1] ?? null)->not->toBeNull()
        ->and($first->getContent())->toContain('nonce="'.$m[1].'"')
        ->and($this->get('/login')->headers->get('Content-Security-Policy'))->not->toBe($csp);
    expect(preg_match('/script-src[^;]*unsafe-inline/', $csp))->toBe(0);
});
