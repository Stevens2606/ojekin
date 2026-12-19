<?php

namespace Tests\Feature;

use App\Support\Asset;
use Tests\TestCase;

class AssetTest extends TestCase
{
    public function test_versi_file_mengikuti_waktu_ubahnya(): void
    {
        $this->assertStringEndsWith('js/driver.js?v='.filemtime(public_path('js/driver.js')), Asset::url('js/driver.js'));
    }

    public function test_file_yang_tidak_ada_tidak_membuat_error(): void
    {
        $this->assertStringEndsWith('js/tidak-ada.js', Asset::url('js/tidak-ada.js'));
    }
}
