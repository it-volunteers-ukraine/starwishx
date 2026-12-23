<?php

/**
 * BlocksCore::enqueueEditorAssets(): the shared editor helper (built from
 * inc/blocks/Assets/editor-controls.tsx) is enqueued from its build output
 * with the dependencies and version of its .asset.php, plus the inline
 * window.starwishxBlockEditor data.
 *
 * The build output is gitignored. When no build exists the test writes a
 * stand-in bundle and manifest, and removes them again afterwards; a real
 * build is left untouched and only checked against its own manifest.
 *
 * File: tests/php/Blocks/EditorAssetsTest.php
 */

declare(strict_types=1);

namespace Starwishx\Tests\Blocks;

use Blocks\Core\BlocksCore;
use WP_UnitTestCase;

final class EditorAssetsTest extends WP_UnitTestCase
{
    private const string FILE     = 'inc/blocks/Assets/build/editor-controls.js';
    private const string MANIFEST = 'inc/blocks/Assets/build/editor-controls.asset.php';
    private const string HANDLE   = 'starwishx-block-editor-media';

    /** Paths this test created, removed in tear_down(). */
    private array $created = [];

    public function set_up(): void
    {
        parent::set_up();
        $GLOBALS['wp_scripts'] = null;

        $file     = get_theme_file_path(self::FILE);
        $manifest = get_theme_file_path(self::MANIFEST);
        if (is_file($file) && is_file($manifest)) {
            return;
        }

        if (! is_dir(dirname($file))) {
            mkdir(dirname($file), 0777, true);
            $this->created[] = dirname($file);
        }
        foreach ([
            $file     => "/* stand-in */\n",
            $manifest => "<?php return array('dependencies' => array('react-jsx-runtime', 'wp-core-data', 'wp-hooks'), 'version' => 'test-hash');\n",
        ] as $path => $contents) {
            if (! is_file($path)) {
                file_put_contents($path, $contents);
                $this->created[] = $path;
            }
        }
    }

    public function tear_down(): void
    {
        foreach (array_reverse($this->created) as $path) {
            is_dir($path) ? rmdir($path) : unlink($path);
        }
        $GLOBALS['wp_scripts'] = null;
        parent::tear_down();
    }

    public function test_enqueues_the_built_helper_with_its_manifest(): void
    {
        BlocksCore::instance()->enqueueEditorAssets();

        $this->assertTrue(wp_script_is(self::HANDLE, 'enqueued'));

        $script   = wp_scripts()->registered[self::HANDLE];
        $manifest = include get_theme_file_path(self::MANIFEST);

        $this->assertSame(get_theme_file_uri(self::FILE), $script->src);
        $this->assertSame($manifest['dependencies'], $script->deps);
        $this->assertSame($manifest['version'], $script->ver);
        // getMedia() reads the "core" store, which only wp-core-data registers.
        $this->assertContains('wp-core-data', $script->deps);
    }

    public function test_prints_the_editor_config_before_the_helper(): void
    {
        BlocksCore::instance()->enqueueEditorAssets();

        $before = implode("\n", (array) wp_scripts()->get_data(self::HANDLE, 'before'));

        $this->assertStringContainsString('window.starwishxBlockEditor = ', $before);
        $this->assertStringContainsString('"mediaControl":"media"', $before);
        $this->assertStringContainsString('"termControl":"term"', $before);
    }
}
