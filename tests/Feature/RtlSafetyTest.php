<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * A page read right to left (Arabic, Urdu, Hebrew) scrolls sideways when something is parked far off the left edge
 * ("left: -9999px"), which made the whole phone layout shift. Hidden helpers must stay in place instead.
 */
class RtlSafetyTest extends TestCase
{
    public function test_nothing_is_parked_off_the_left_edge(): void
    {
        $roots = [resource_path('views'), resource_path('css'), app_path('Http/Controllers')];
        $bad = [];

        foreach ($roots as $root) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)) as $file) {
                if (! in_array($file->getExtension(), ['php', 'scss', 'css'], true)) {
                    continue;
                }
                if (preg_match('/left\s*:\s*-\d{3,}px/', file_get_contents($file->getPathname()))) {
                    $bad[] = $file->getPathname();
                }
            }
        }

        $this->assertSame([], $bad, 'These files hide something with a large negative left offset, which breaks right-to-left pages.');
    }

    public function test_the_skip_link_is_hidden_without_a_sideways_offset(): void
    {
        $css = file_get_contents(resource_path('css/site.scss'));

        $this->assertStringContainsString('.skip-link', $css);
        $this->assertStringNotContainsString('left: -999px', $css);
    }
}
