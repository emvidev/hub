<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;

const FROZEN_MIGRATIONS = [
    '0001_01_01_000000_create_users_table.php' => '1da15248bad1d8867b3c48b3cbce2f4988870557be45b3fbc789993c489ffa32',
    '0001_01_01_000001_create_cache_table.php' => 'fbb4665e5a977e71df4e74ec75b3c06ca4f17ad0de7138fe9786639189978e77',
    '0001_01_01_000002_create_jobs_table.php' => 'df4910687180313a14a3f96a8bddd808ae145ed1b107cd772caf865c0dc2b746',
    '2024_01_01_000000_create_passkeys_table.php' => '9260be418e27e953956984969604cb7fd53189f8644c11311556551be89ee789',
    '2026_12_02_141947_create_workspaces_table.php' => '7ad23d18af2b3bc908fe00ae1d9d88397ade0789a6956ea559dc88c627343702',
    '2026_12_02_141948_create_workspace_user_table.php' => 'bc057c8a6c964a796b752b98675150fbcf7d848a32df1de703d28888c5023c69',
    '2026_12_02_141949_create_clients_table.php' => '5b71bcd8dac91eb10b0dd1a452c953ee193df22b82ac874c577276d89b290fab',
    '2026_12_02_141950_create_catalog_items_table.php' => '60f90d9c10268e91b5a77a3a88c1d4f04edfa9d8807fbbcfa523c244b77f4ad5',
    '2026_12_02_141951_create_purchases_table.php' => '58421c2de47ef67cb468b8a5428e81761aa2de56498401bf1ed65b16b447b2c2',
    '2026_12_02_141952_create_charges_table.php' => '1246ca9ecc0dfd81833bc021e97e7c17d9a3d6c1d352e649b4a40d414d0f1dc3',
    '2026_12_02_141953_create_email_logs_table.php' => 'ef57df2cc663ea75e340595a62700451e735217f3c82e2ce9714c9e7ca17bd98',
    '2026_12_02_141954_create_activities_table.php' => '230651c4acbb51492d36e5f863a36305cf2cc9118baeaba241247f12d7450bbb',
    '2026_12_03_074848_create_feedback_tables.php' => '80e2f22022d8534e4e8b3f9ab4186849d369435980998ff6d26e328a288fb14f',
    '2026_12_03_130938_create_social_accounts_table.php' => '2e64529094f25dbe4068864c20af1355e2c18c46a7c82f569500253a9da75b0d',
];

function extractMethodBody(string $source, string $methodName): ?string
{
    $tokens = token_get_all($source);
    $count = count($tokens);

    for ($i = 0; $i < $count; $i++) {
        $token = $tokens[$i];
        if (! is_array($token) || $token[0] !== T_FUNCTION) {
            continue;
        }

        $nextIndex = $i + 1;
        while ($nextIndex < $count && is_array($tokens[$nextIndex]) && $tokens[$nextIndex][0] === T_WHITESPACE) {
            $nextIndex++;
        }

        if ($nextIndex >= $count || ! is_array($tokens[$nextIndex]) || $tokens[$nextIndex][0] !== T_STRING) {
            continue;
        }

        if ($tokens[$nextIndex][1] !== $methodName) {
            continue;
        }

        $bodyStart = $nextIndex + 1;
        while ($bodyStart < $count && $tokens[$bodyStart] !== '{') {
            $bodyStart++;
        }

        if ($bodyStart >= $count) {
            return null;
        }

        $depth = 0;
        $body = '';

        for ($j = $bodyStart; $j < $count; $j++) {
            $part = $tokens[$j];
            $text = is_array($part) ? $part[1] : $part;
            $body .= $text;

            if ($part === '{' || (is_array($part) && in_array($part[0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true))) {
                $depth++;
            } elseif ($part === '}') {
                $depth--;
                if ($depth === 0) {
                    return $body;
                }
            }
        }
    }

    return null;
}

it('keeps launched migrations frozen', function (): void {
    foreach (FROZEN_MIGRATIONS as $filename => $expectedHash) {
        $path = database_path('migrations/'.$filename);

        expect(is_file($path))->toBeTrue('Launched migrations must not be edited. Create a new migration instead.')
            ->and(hash_file('sha256', $path))->toBe($expectedHash, 'Launched migrations must not be edited. Create a new migration instead.');
    }
});

it('checks new migrations for destructive operations and requires down()', function (): void {
    $migrationFiles = glob(database_path('migrations/*.php')) ?: [];
    expect($migrationFiles)->not->toBeEmpty();
    $destructivePatterns = [
        'dropColumn',
        'dropIfExists',
        'Schema::drop(',
        'renameColumn',
        'Schema::rename(',
        '->change()',
        'truncate(',
        'DB::statement(',
        '->delete()',
        'DB::unprepared(',
        'dropSoftDeletes',
        'dropTimestamps',
        'dropMorphs',
        'dropRememberToken',
    ];

    foreach ($migrationFiles as $path) {
        $filename = basename($path);
        if (array_key_exists($filename, FROZEN_MIGRATIONS)) {
            continue;
        }

        $contents = file_get_contents($path);
        expect($contents)->toBeString();

        $downBody = extractMethodBody((string) $contents, 'down');
        expect($downBody)->not->toBeNull("Migration [{$filename}] must define a down() method.");

        $upBody = extractMethodBody((string) $contents, 'up');
        expect($upBody)->not->toBeNull("Migration [{$filename}] must define an up() method.");

        $isOwnerApproved = preg_match('/\/\/\s*owner-approved:\s*Phase\s+\d+/i', (string) $contents) === 1;
        if ($isOwnerApproved) {
            continue;
        }

        foreach ($destructivePatterns as $pattern) {
            expect(str_contains((string) $upBody, $pattern))
                ->toBeFalse('Possibly destructive migration: get owner approval in the phase spec and add `// owner-approved: Phase N`.');
        }
    }
});

it('rolls back all migrations cleanly and migrates again from empty', function (): void {
    $migrationFiles = glob(database_path('migrations/*.php')) ?: [];

    $rollbackExit = Artisan::call('migrate:rollback', [
        '--step' => count($migrationFiles),
        '--force' => true,
    ]);

    expect($rollbackExit)->toBe(0)
        ->and(Schema::hasTable('users'))->toBeFalse()
        ->and(Schema::hasTable('purchases'))->toBeFalse();

    $migrateExit = Artisan::call('migrate', ['--force' => true]);

    expect($migrateExit)->toBe(0)
        ->and(Schema::hasTable('users'))->toBeTrue()
        ->and(Schema::hasTable('workspaces'))->toBeTrue()
        ->and(Schema::hasTable('clients'))->toBeTrue()
        ->and(Schema::hasTable('catalog_items'))->toBeTrue()
        ->and(Schema::hasTable('purchases'))->toBeTrue()
        ->and(Schema::hasTable('charges'))->toBeTrue()
        ->and(Schema::hasTable('email_logs'))->toBeTrue()
        ->and(Schema::hasTable('activities'))->toBeTrue()
        ->and(Schema::hasTable('social_accounts'))->toBeTrue();
});
