<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Mode gelap: skrip tema inline dipasang di <head> setiap layout sebelum CSS (tanpa kedipan tema salah),
 * dan tombol toggle tersedia di navbar publik, halaman auth, dan panel admin.
 */
class DarkModeTest extends TestCase
{
    use RefreshDatabase;

    private function assertThemeReady(string $html, bool $withToggle = true): void
    {
        $head = substr($html, 0, (int) strpos($html, '</head>'));

        $this->assertStringContainsString("localStorage.getItem(KEY)", $head);
        $this->assertStringContainsString("prefers-color-scheme: dark", $head);
        $this->assertStringContainsString("root.classList.toggle('dark'", $head);
        // Skrip tema harus jalan sebelum stylesheet dimuat
        $script = strpos($head, 'thriftlo-theme');
        $css = strpos($head, '.css');
        $this->assertNotFalse($script);
        $this->assertNotFalse($css);
        $this->assertLessThan($css, $script);

        if ($withToggle) {
            $this->assertStringContainsString('data-theme-toggle', $html);
            $this->assertStringContainsString('aria-pressed', $html);
        }
    }

    public static function guestPages(): array
    {
        return [
            'beranda (layout market)' => ['/'],
            'masuk (auth-shell)' => ['/login'],
            'daftar' => ['/register'],
            'lupa password (layout guest)' => ['/forgot-password'],
        ];
    }

    #[DataProvider('guestPages')]
    public function test_public_and_auth_pages_load_theme_before_css_and_show_toggle(string $url): void
    {
        $this->assertThemeReady($this->get($url)->assertOk()->getContent());
    }

    public function test_seller_buyer_and_admin_layouts_have_theme_toggle(): void
    {
        $seller = User::factory()->create(['role' => 'penjual', 'seller_status' => 'verified']);
        $buyer = User::factory()->create(['role' => 'pembeli']);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->assertThemeReady($this->actingAs($seller)->get('/dashboard')->assertOk()->getContent());
        $this->assertThemeReady($this->actingAs($buyer)->get(route('bookings.index'))->assertOk()->getContent());
        $this->assertThemeReady($this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()->getContent());
        $this->assertThemeReady($this->actingAs($admin)->get(route('admin.analytics'))->assertOk()->getContent());
    }

    public function test_standalone_error_page_also_avoids_theme_flash(): void
    {
        $this->assertThemeReady(view('errors.413')->render(), withToggle: false);
    }

    public function test_pages_carry_dark_variants_and_tailwind_uses_class_strategy(): void
    {
        $this->assertMatchesRegularExpression("/darkMode:\s*'class'/", file_get_contents(base_path('tailwind.config.js')));

        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('dark:bg-slate-950', $html); // latar halaman
        $this->assertStringContainsString('dark:bg-slate-900', $html); // navbar/kartu
        $this->assertStringContainsString('dark:text-slate-200', $html);
    }

    public function test_product_photos_are_never_color_inverted(): void
    {
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('views'), \FilesystemIterator::SKIP_DOTS));
        foreach ([...iterator_to_array($files, false), new \SplFileInfo(resource_path('css/app.css'))] as $file) {
            $this->assertDoesNotMatchRegularExpression('/dark:(?:[\w-]+:)*invert|filter:\s*invert|hue-rotate/', file_get_contents($file->getPathname()), $file->getPathname());
        }
    }
}
