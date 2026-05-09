<?php

namespace Saberaldda\LaravelPowerSync\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class GenerateKeysCommand extends Command
{
    protected $signature = 'powersync:generate-keys
                            {--force : Overwrite existing keys}
                            {--bits=2048 : RSA key size in bits (2048 or 4096)}
                            {--dir=powersync : Sub-directory inside storage/ to write keys into}';

    protected $description = 'Generate an RSA key pair for PowerSync JWT signing';

    public function handle(): int
    {
        $dir         = $this->option('dir');
        $bits        = (int) $this->option('bits');
        $storagePath = storage_path($dir);

        if (! in_array($bits, [2048, 4096], true)) {
            $this->error('--bits must be 2048 or 4096.');
            return self::FAILURE;
        }

        if (! File::isDirectory($storagePath)) {
            File::makeDirectory($storagePath, 0750, true);
        }

        $privatePath = $storagePath.'/private.key';
        $publicPath  = $storagePath.'/public.key';

        if (File::exists($privatePath) && ! $this->option('force')) {
            $this->warn('Keys already exist at '.$privatePath);
            $this->line('Use <comment>--force</comment> to overwrite.');
            return self::FAILURE;
        }

        $key = openssl_pkey_new([
            'digest_alg'       => 'sha256',
            'private_key_bits' => $bits,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]);

        if (! $key) {
            $this->error('OpenSSL key generation failed. Ensure the OpenSSL extension is enabled.');
            return self::FAILURE;
        }

        openssl_pkey_export($key, $privatePem);
        $publicPem = openssl_pkey_get_details($key)['key'];

        File::put($privatePath, $privatePem);
        File::put($publicPath, $publicPem);

        // Restrict private key read permissions on POSIX systems
        if (DIRECTORY_SEPARATOR === '/') {
            chmod($privatePath, 0600);
        }

        $kid = 'powersync-'.substr(md5($publicPem), 0, 10);

        $this->info('RSA-'.$bits.' key pair generated.');
        $this->newLine();
        $this->line('  <info>Private key:</info> '.$privatePath);
        $this->line('  <info>Public key: </info> '.$publicPath);
        $this->newLine();
        $this->line('Add to your <comment>.env</comment>:');
        $this->newLine();
        $this->line('  POWERSYNC_PRIVATE_KEY='.$dir.'/private.key');
        $this->line('  POWERSYNC_PUBLIC_KEY='.$dir.'/public.key');
        $this->line('  POWERSYNC_KID='.$kid);
        $this->line('  POWERSYNC_URL=https://<your-instance>.powersync.journeyapps.com');
        $this->newLine();
        $this->warn('Never commit private.key to version control — add storage/'.$dir.'/*.key to .gitignore');

        return self::SUCCESS;
    }
}
