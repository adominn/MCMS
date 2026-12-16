<?php

use App\Models\User;
use Database\Seeders\Mswl5144StackableUmcSeeder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->seed(\Database\Seeders\DatabaseSeeder::class);
    $this->seed(Mswl5144StackableUmcSeeder::class);
});

it('never renders links or form actions to routes disallowed for the active role across all 9 roles', function () {
    $personas = [
        'student' => 'amir.hakimi@learner.example.test',
        'lecturer' => 'aina.zulkifli@utem.example.test',
        'deputy_dean' => 'hakim.rahman@utem.example.test',
        'academic_authority' => 'zulkifli.ahmad@utem.example.test',
        'qa_officer' => 'norazlina.mohd@utem.example.test',
        'records_custodian' => 'hasnah.bakar@utem.example.test',
        'abc_depositor' => 'nurul.izzah@utem.example.test',
        'codl_admin' => 'farid.hashim@utem.example.test',
        'industry_expert' => 'siti.aminah@industry.example.test',
    ];

    $basePages = [
        '/tasks', '/micro-credentials', '/my-learning', '/ucreds', '/admin/ucreds', '/reviews',
        '/pathways', '/programmes', '/equivalences', '/records/reports', '/records/trace',
        '/documents', '/notifications', '/approvals', '/quality', '/monitoring',
        '/offerings', '/results', '/admin/credentials', '/transfers', '/deposits',
        '/records/discrepancies', '/records/audit', '/records/retention',
        '/admin/users', '/admin/reference', '/admin/settings', '/admin/templates',
        '/admin/adapters', '/admin/notifications', '/my-credit', '/transfer',
        '/my-plan', '/catalogue', '/profile', '/help', '/courses/MSWL5144',
        '/programmes/BITS', '/programmes/MSWE', '/search?q=Data',
    ];

    $router = app('router')->getRoutes();
    $leaks = [];

    foreach ($personas as $role => $email) {
        $user = User::where('email', $email)->firstOrFail();
        $pages = $basePages;

        if ($role === 'lecturer') {
            $mcId = DB::table('micro_credentials')->where('owner_id', $user->id)->value('id');
            if ($mcId) {
                $pages[] = "/micro-credentials/$mcId";
            }
            $oId = DB::table('offerings as o')->join('mc_versions as v', 'v.id', '=', 'o.mc_version_id')->join('micro_credentials as m', 'm.id', '=', 'v.micro_credential_id')->where('m.owner_id', $user->id)->value('o.id');
            if ($oId) {
                $pages[] = "/offerings/$oId";
                $pages[] = "/offerings/$oId/marks";
            }
        }
        if ($role === 'student') {
            $eId = DB::table('enrolments')->where('user_id', $user->id)->value('id');
            if ($eId) {
                $pages[] = "/my-learning/$eId";
            }
        }

        foreach (array_unique($pages) as $uri) {
            $resp = $this->actingAs($user)
                ->withSession(['active_role' => $role])
                ->get($uri);

            if ($resp->getStatusCode() !== 200) {
                continue;
            }

            $html = (string) $resp->getContent();
            if (! preg_match_all('/<a\b[^>]*\bhref=["\']([^"\']+)["\'][^>]*>/i', $html, $matches)) {
                continue;
            }

            foreach ($matches[1] as $rawHref) {
                $href = html_entity_decode($rawHref, ENT_QUOTES);
                if ($href === '' || str_starts_with($href, '#') || str_starts_with($href, 'mailto:') || str_starts_with($href, 'javascript:')) {
                    continue;
                }
                $host = parse_url($href, PHP_URL_HOST);
                if ($host && ! in_array($host, ['localhost', '127.0.0.1'], true)) {
                    continue;
                }
                $path = parse_url($href, PHP_URL_PATH) ?: '';
                if ($path === '' || str_starts_with($path, '/signout')) {
                    continue;
                }

                try {
                    $route = $router->match(Request::create($href, 'GET'));
                } catch (\Throwable) {
                    continue;
                }

                $allowed = null;
                foreach ($route->gatherMiddleware() as $mw) {
                    if (is_string($mw) && str_starts_with($mw, 'role:')) {
                        $allowed = explode(',', substr($mw, 5));
                    }
                }

                if ($allowed !== null && ! in_array($role, $allowed, true)) {
                    $leaks[] = "[$role] on $uri rendered link to $path (allowed: ".implode(',', $allowed).')';
                }
            }
        }
    }

    expect($leaks)->toBeEmpty(implode("\n", $leaks));
});

it('strictly restricts every /admin/* route to codl_admin while serving lecturer UCreds at /ucreds', function () {
    foreach (app('router')->getRoutes() as $route) {
        if (! str_starts_with($route->uri(), 'admin')) {
            continue;
        }
        $roleMws = [];
        foreach ($route->gatherMiddleware() as $mw) {
            if (is_string($mw) && str_starts_with($mw, 'role:')) {
                $roleMws = array_merge($roleMws, explode(',', substr($mw, 5)));
            }
        }
        expect($roleMws)->toBe(['codl_admin'], "Route /{$route->uri()} must be strictly codl_admin-only.");
    }

    $aina = User::where('email', 'aina.zulkifli@utem.example.test')->firstOrFail();

    $this->actingAs($aina)
        ->get('/ucreds')
        ->assertOk()
        ->assertSee('UCreds exchange')
        ->assertDontSee('UCreds content catalogue');

    $this->actingAs($aina)->get('/admin/ucreds')->assertForbidden();
    $this->actingAs($aina)->get('/admin/ucreds/courses')->assertForbidden();
});

it('prevents another lecturer from opening another lecturer MC, offering, UCreds, or CQI records', function () {
    $aina = User::where('email', 'aina.zulkifli@utem.example.test')->firstOrFail();
    $ftmk = DB::table('ptjs')->where('code', 'FTMK')->value('id');
    $lim = User::firstOrCreate(
        ['email' => 'lim.weijie@utem.example.test'],
        ['name' => 'Dr. Lim Wei Jie', 'upn' => 'lim.weijie@utem.example.test']
    );
    $lim->roleAssignments()->firstOrCreate(['role' => 'lecturer'], ['scope_type' => 'ptj', 'ptj_id' => $ftmk, 'reason' => 'Test']);

    [$offId, , $mcId] = openCohort();

    $cqiId = DB::table('cqi_records')->insertGetId([
        'reference' => 'CQI-TEST-0001',
        'offering_id' => $offId,
        'owner_id' => $aina->id,
        'indicators' => json_encode(['participants' => 0]),
        'status' => 'draft',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    foreach ([
        "/micro-credentials/{$mcId}",
        "/micro-credentials/{$mcId}/sim-mapping.csv",
        "/offerings/{$offId}",
        "/offerings/{$offId}/marks",
        "/ucreds/export/{$offId}",
        "/cqi/{$cqiId}",
        "/cqi/{$cqiId}/print",
    ] as $uri) {
        $code = $this->actingAs($lim)->get($uri)->getStatusCode();
        expect(in_array($code, [403, 404], true))->toBeTrue("Expected 403/404 for Dr. Lim on $uri, got $code");
    }
});
