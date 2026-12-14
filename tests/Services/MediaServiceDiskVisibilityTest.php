<?php

namespace Tests\Services;

use Illuminate\Support\Facades\Storage;
use NextDeveloper\Commons\Services\MediaService;
use ReflectionMethod;
use Tests\TestCase;

/**
 * Files saved to a filesystem disk keep the disk's visibility: private disks give no URL,
 * a disk configured as public stores a public object and records its URL as cdn_url.
 */
class MediaServiceDiskVisibilityTest extends TestCase
{
    public function test_a_private_disk_stores_a_private_object_without_url(): void
    {
        config(['filesystems.disks.media-private-test' => ['driver' => 'local', 'root' => storage_path('framework/testing/private'), 'visibility' => 'private']]);
        Storage::fake('media-private-test');

        $saved = $this->saveToDisk('media-private-test');

        $this->assertNull($saved['cdn_url']);
        $this->assertSame('private', $saved['custom_properties']['privacy']);
        $this->assertSame('private', Storage::disk('media-private-test')->getVisibility($saved['custom_properties']['path']));
    }

    public function test_a_public_disk_stores_a_public_object_with_its_url(): void
    {
        config(['filesystems.disks.media-public-test' => ['driver' => 'local', 'root' => storage_path('framework/testing/public'), 'url' => 'https://cdn.example.invalid', 'visibility' => 'public']]);
        Storage::fake('media-public-test', ['url' => 'https://cdn.example.invalid']);

        $saved = $this->saveToDisk('media-public-test');
        $path = $saved['custom_properties']['path'];

        $this->assertSame('https://cdn.example.invalid/'.$path, $saved['cdn_url']);
        $this->assertSame('public', $saved['custom_properties']['privacy']);
        $this->assertSame('public', Storage::disk('media-public-test')->getVisibility($path));
    }

    /**
     * @return array<string, mixed>
     */
    private function saveToDisk(string $disk): array
    {
        $file = tempnam(sys_get_temp_dir(), 'media').'.png';
        file_put_contents($file, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));

        $method = new ReflectionMethod(MediaService::class, 'saveToDisk');
        $method->setAccessible(true);

        return $method->invoke(null, $file, $disk);
    }
}
