<?php

namespace Saberaldda\LaravelPowerSync\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class InstallCommand extends Command
{
    protected $signature = 'powersync:install
                            {--force : Overwrite already-published files}';

    protected $description = 'Publish the PowerSync config, add .gitignore entries, and generate keys';

    public function handle(): int
    {
        $this->info('Installing Laravel PowerSync...');
        $this->newLine();

        // 1. Publish config
        $this->call('vendor:publish', [
            '--tag'   => 'powersync-config',
            '--force' => $this->option('force'),
        ]);

        // 2. Add storage/powersync/*.key to .gitignore
        $this->protectKeyFiles();

        // 3. Generate keys if they don't exist yet
        $this->newLine();
        $this->line('Generating RSA key pair...');
        $this->call('powersync:generate-keys');

        $this->newLine();
        $this->info('Done! Next steps:');
        $this->newLine();
        $this->line('  1. Copy the POWERSYNC_* lines above into your <comment>.env</comment>');
        $this->line('  2. Set <comment>POWERSYNC_URL</comment> to your PowerSync instance URL');
        $this->line('  3. Register tables in <comment>config/powersync.php</comment>');
        $this->line('  4. (Optional) Add extra JWT claims or upload auth in a service provider:');
        $this->newLine();
        $this->line('     <comment>PowerSync::buildTokenWith(fn($user, $req) => [</comment>');
        $this->line("     <comment>    'organization_id' => \$req->input('organization_id'),</comment>");
        $this->line('     <comment>]);</comment>');
        $this->newLine();
        $this->line('  5. Configure your PowerSync dashboard JWKS URL to:');
        $this->line('     <comment>'.url(config('powersync.route_prefix', 'api/powersync').'/keys').'</comment>');
        $this->newLine();

        return self::SUCCESS;
    }

    private function protectKeyFiles(): void
    {
        $gitignorePath = base_path('.gitignore');
        $entry         = 'storage/powersync/*.key';

        if (! File::exists($gitignorePath)) {
            return;
        }

        $contents = File::get($gitignorePath);

        if (str_contains($contents, $entry)) {
            $this->line('<info>✓</info> .gitignore already contains key protection.');
            return;
        }

        File::append($gitignorePath, PHP_EOL.'# PowerSync RSA keys'.PHP_EOL.$entry.PHP_EOL);
        $this->line('<info>✓</info> Added <comment>'.$entry.'</comment> to .gitignore');
    }
}
