<?php

namespace AmpedWeb\GlideInABox\Tests\Concerns;

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

/**
 * A default server, main, reading the public disk, and a second server, otherserver, reading its own folder. Both
 * folders hold a cat.png; only otherserver has only-other.png.
 */
trait ConfiguresTwoServers
{
    private string $otherSource;

    private function setUpTwoServers(): void
    {
        $this->otherSource = storage_path('framework/testing/glide-other-source');
        File::ensureDirectoryExists($this->otherSource);
        File::copy(__DIR__ . '/../fixtures/cat.png', $this->otherSource . '/only-other.png');
        File::put($this->otherSource . '/cat.png', self::sevenByThreePng());

        $this->configureServers(defaultSignatureKey: null, otherSignatureKey: null);
    }

    private function tearDownTwoServers(): void
    {
        File::deleteDirectory($this->otherSource);
        Storage::deleteDirectory('.cache');
    }

    private function configureServers(?string $defaultSignatureKey, ?string $otherSignatureKey): void
    {
        $presets = ['small' => ['w' => 20, 'h' => 20, 'fit' => 'crop']];

        Config::set('glideinabox.servers', [
            [
                'server_key' => 'main',
                'is_default' => true,
                'source' => public_path('storage'),
                'signature_key' => $defaultSignatureKey,
                'presets' => $presets,
            ],
            [
                'server_key' => 'otherserver',
                'source' => $this->otherSource,
                'signature_key' => $otherSignatureKey,
                'presets' => $presets,
            ],
        ]);
    }

    private static function sevenByThreePng(): string
    {
        $image = imagecreatetruecolor(7, 3);
        self::assertNotFalse($image);
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }
}
