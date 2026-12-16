<?php

use App\Models\User;
use Database\Seeders\DatabaseSeeder;

beforeEach(function () {
    config(['mcms.stub_idp' => true]);
    $this->seed(DatabaseSeeder::class);
    $this->aina = User::where('name', 'Dr. Aina Zulkifli')->first();
    $this->hakim = User::where('name', 'Hakim Rahman')->first();
});

it('renders search toolbar, status filters, and sort selector on cohort marks table', function () {
    [$o, $v1, $mc, $people] = runningCohort();

    $res = $this->actingAs($this->aina)->get("/offerings/$o/marks");

    $res->assertOk()
        ->assertSee('Cohort Marks &amp; Results', false)
        ->assertSee('name="q"', false)
        ->assertSee('Search learner or matric...')
        ->assertSee('name="sort"', false)
        ->assertSee('value="name"', false)
        ->assertSee('value="score_desc"', false)
        ->assertSee('value="score_asc"', false)
        ->assertSee('status=all', false)
        ->assertSee('status=completed', false)
        ->assertSee('status=pending', false)
        ->assertSee('status=held', false);

    // Search and status filters narrow the cohort rows cleanly
    $this->actingAs($this->aina)->get("/offerings/$o/marks?q=Amir&status=pending&sort=score_desc")
        ->assertOk()
        ->assertSee('Amir Hakimi')
        ->assertDontSee('Bee Tan');
});

it('renders cohort marks search and sort controls in Bahasa Melayu when BM locale is active', function () {
    [$o, $v1, $mc, $people] = runningCohort();

    $this->actingAs($this->aina)->post('/language', ['lang' => 'ms']);
    $res = $this->actingAs($this->aina)->get("/offerings/$o/marks");

    $res->assertOk()
        ->assertSee(__('Cohort Marks & Results', [], 'ms'))
        ->assertSee(__('Search learner or matric...', [], 'ms'))
        ->assertSee(__('Sort: Name A–Z', [], 'ms'));
});
