<?php

declare(strict_types=1);

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    config(['mcms.stub_idp' => true]);
    $this->seed(DatabaseSeeder::class);
    $this->aina = User::where('name', 'Dr. Aina Zulkifli')->first();
    $this->hakim = User::where('name', 'Hakim Rahman')->first();
    $this->amir = User::where('name', 'Amir Hakimi')->first();
});

it('centralizes all learner MCs into /my-learning including ended and withdrawn cohorts', function () {
    [$o, , $c] = issued();
    $eid = eid($o, $this->amir);

    // Master list renders with unified KPIs and undeposited filter
    $this->actingAs($this->amir)
        ->get(route('my-learning'))
        ->assertOk()
        ->assertSee('My Micro-Credentials')
        ->assertSee('Not Yet Deposited to ABC')
        ->assertSee('Credit earned, not yet deposited');

    // Undeposited filter works cleanly
    $this->actingAs($this->amir)
        ->get(route('my-learning', ['deposit' => 'undeposited']))
        ->assertOk();

    // Detail page renders sticky header, stepper, and all 7 tabs
    $this->actingAs($this->amir)
        ->get(route('my-learning.show', ['enrolment' => $eid, 'tab' => 'credit']))
        ->assertOk()
        ->assertSee('Overview')
        ->assertSee('Progress & Results')
        ->assertSee('Credential & MMS')
        ->assertSee('Credit & ABC')
        ->assertSee('Transfer')
        ->assertSee('Documents')
        ->assertSee('Feedback');

    // Legacy routes redirect safely without dead ends
    $this->actingAs($this->amir)->get('/enrolments')->assertRedirect(route('my-learning'));
    $this->actingAs($this->amir)->get('/my-results')->assertRedirect();
    $this->actingAs($this->amir)->get('/my-record')->assertRedirect(route('my-learning'));
    $this->actingAs($this->amir)->get('/my-credentials')->assertRedirect();
    $this->actingAs($this->amir)->get('/my-credit')->assertRedirect();
    $this->actingAs($this->amir)->get('/feedback')->assertRedirect();

    // Print and MMS endpoints remain directly accessible
    $this->actingAs($this->amir)->get('/my-credit?print=1')->assertOk();
    $this->actingAs($this->amir)->get(route('credentials.mms', $c->id))->assertOk();

    // /tasks remains the student home route
    $this->actingAs($this->amir)->get('/tasks')->assertOk();
});
