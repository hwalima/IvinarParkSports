<?php

namespace App\Console\Commands;

use App\Demo\DemoMeet;
use App\Models\Event;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * php artisan arena:demo          build (or rebuild) the showcase meet
 * php artisan arena:demo --wipe   remove it and its demo accounts
 */
class DemoCommand extends Command
{
    protected $signature = 'arena:demo
        {--wipe : Remove the demo meet, schools, athletes and accounts}
        {--password= : Password for every demo account (a new one is made if left out)}
        {--force : Allow it on a production server}';

    protected $description = 'Build a showcase meet with a heat or flight at every results stage, and one sign-in per official role';

    public const ACCOUNTS_FILE = 'demo-accounts.txt';

    public function handle(DemoMeet $demo): int
    {
        if (app()->isProduction() && ! $this->option('force')) {
            $this->error('This is a production server. Add --force if you really want the demo meet here.');

            return self::FAILURE;
        }

        if ($this->option('wipe')) {
            $gone = $demo->wipe();
            Storage::disk('local')->delete(self::ACCOUNTS_FILE);
            $this->info("Removed {$gone['events']} demo meet(s), {$gone['schools']} schools, {$gone['athletes']} athletes and {$gone['users']} accounts.");

            return self::SUCCESS;
        }

        $password = (string) ($this->option('password') ?: Str::password(12, symbols: false));
        if (strlen($password) < 8) {
            $this->error('Use a password of at least 8 characters.');

            return self::FAILURE;
        }

        $this->components->task('Building the demo meet', function () use ($demo, $password, &$built) {
            $built = $demo->build($password);
        });

        /** @var array{event: Event, accounts: array<string, array{email: string, name: string, role: string}>, stages: list<array{item: string, stage: string, try: string}>} $built */
        $this->newLine();
        $this->line("  <options=bold>{$built['event']->name}</> (today, ".count($built['stages']).' programme items)');
        $this->table(['Programme item', 'Stage', 'Try this'], array_map(fn ($s) => [$s['item'], $s['stage'], $s['try']], $built['stages']));

        $this->table(['Sign in as', 'Role'], array_map(fn ($a) => [$a['email'], $a['role']], array_values($built['accounts'])));

        $lines = ['ARENA demo accounts ('.now()->toDateTimeString().')', 'Every account uses this password: '.$password, ''];
        foreach ($built['accounts'] as $account) {
            $lines[] = str_pad($account['email'], 34).$account['role'];
        }
        Storage::disk('local')->put(self::ACCOUNTS_FILE, implode(PHP_EOL, $lines).PHP_EOL);

        $this->line('  Every demo account uses the same password: <options=bold>'.$password.'</>');
        $this->line('  It is also saved in '.Storage::disk('local')->path(self::ACCOUNTS_FILE).' (not in git).');
        $this->line('  Run <options=bold>php artisan arena:demo</> again to reset it, or <options=bold>--wipe</> to remove it.');

        return self::SUCCESS;
    }
}
