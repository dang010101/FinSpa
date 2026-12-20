<?php

namespace Tests\Feature;

use Tests\ImageRenderer;
use Tests\TestCase;

class ProductImageTest extends TestCase
{
    private const PRODUCT_ASSETS = [
        'Dầu gội thảo mộc' => 'daugoithaomoc',
        'Kem dưỡng ẩm phục hồi' => 'kemduongam',
        'Sữa rửa mặt dịu nhẹ' => 'suaruamat',
        'Tinh chất vitamin C' => 'tinhchatvitamin',
        'Ủ tóc phục hồi' => 'utoc',
        'Xịt dưỡng da ban ngày' => 'xitduongda',
    ];

    private const SIZES = '(min-width: 992px) 33vw, (min-width: 576px) 50vw, 100vw';

    public function test_all_six_seeded_products_render_their_bundled_image_and_srcset(): void
    {
        foreach (self::PRODUCT_ASSETS as $name => $asset) {
            $html = ImageRenderer::render('<x-spa-image kind="product" :name="$name" />', ['name' => $name]);

            $this->assertStringContainsString('class="spa-photo spa-photo-square"', $html, $name);
            $this->assertStringContainsString('src="'.asset('images/products/'.$asset.'.webp').'"', $html, $name);
            $this->assertStringContainsString('srcset="'.asset('images/products/'.$asset.'-400.webp').' 400w, '.asset('images/products/'.$asset.'.webp').' 800w"', $html, $name);
            $this->assertStringContainsString('sizes="'.self::SIZES.'"', $html, $name);
            $this->assertStringContainsString('alt="'.$name.'"', $html, $name);
            $this->assertStringContainsString('width="800" height="800"', $html, $name);
            $this->assertStringContainsString('loading="lazy"', $html, $name);
            $this->assertStringContainsString('decoding="async"', $html, $name);
            $this->assertStringNotContainsString('fetchpriority', $html, $name);
        }
    }

    public function test_product_matching_normalizes_case_and_whitespace(): void
    {
        $html = ImageRenderer::render('<x-spa-image kind="product" :name="$name" />', ['name' => '  DẦU GỘI THẢO MỘC  ']);

        $this->assertStringContainsString('src="'.asset('images/products/daugoithaomoc.webp').'"', $html);
        $this->assertStringContainsString('class="spa-photo spa-photo-square"', $html);
    }

    public function test_existing_upload_takes_precedence_and_has_no_srcset(): void
    {
        $path = 'catalog/san-pham/daugoithaomoc.webp';
        $html = ImageRenderer::render('<x-spa-image kind="product" :name="$name" :path="$path" />', ['name' => 'Dầu gội thảo mộc', 'path' => $path]);

        $this->assertStringContainsString('src="'.asset('storage/'.$path).'"', $html);
        $this->assertStringContainsString('alt="Dầu gội thảo mộc"', $html);
        $this->assertStringContainsString('width="800" height="520"', $html);
        $this->assertStringNotContainsString('srcset=', $html);
        $this->assertStringNotContainsString('sizes=', $html);
        $this->assertStringNotContainsString('spa-photo-square', $html);
        $this->assertStringNotContainsString('/images/products/', $html);
    }

    public function test_unknown_product_keeps_skincare_fallback_without_srcset(): void
    {
        $html = ImageRenderer::render('<x-spa-image kind="product" name="Sản phẩm chưa có ảnh" />');

        $this->assertStringContainsString('src="'.asset('images/spa/skincare.webp').'"', $html);
        $this->assertStringContainsString('alt="Ảnh minh họa mỹ phẩm không nhãn trên nền đá ivory"', $html);
        $this->assertStringContainsString('width="800" height="520"', $html);
        $this->assertStringNotContainsString('srcset=', $html);
        $this->assertStringNotContainsString('spa-photo-square', $html);
    }

    public function test_service_and_package_rendering_is_unchanged(): void
    {
        $service = ImageRenderer::render('<x-spa-image :name="$name" />', ['name' => 'Gội đầu thư giãn']);
        $this->assertStringContainsString('src="'.asset('images/spa/hair-wash.webp').'"', $service);
        $this->assertStringContainsString('alt="Ảnh minh họa buổi gội đầu thư giãn"', $service);
        $this->assertStringContainsString('width="800" height="520"', $service);
        $this->assertStringNotContainsString('srcset=', $service);
        $this->assertStringNotContainsString('spa-photo-square', $service);

        $productNamedService = ImageRenderer::render('<x-spa-image :name="$name" />', ['name' => 'Dầu gội thảo mộc']);
        $this->assertStringContainsString('src="'.asset('images/spa/hair-wash.webp').'"', $productNamedService);
        $this->assertStringNotContainsString('/images/products/', $productNamedService);
        $this->assertStringNotContainsString('srcset=', $productNamedService);

        $package = ImageRenderer::render('<x-spa-image kind="package" />');
        $this->assertStringContainsString('src="'.asset('images/spa/ritual.webp').'"', $package);
        $this->assertStringContainsString('alt="Ảnh minh họa khăn, tinh dầu và đá massage"', $package);
        $this->assertStringContainsString('width="800" height="520"', $package);
        $this->assertStringNotContainsString('srcset=', $package);
        $this->assertStringNotContainsString('spa-photo-square', $package);
    }

    public function test_priority_keeps_eager_loading_and_high_fetch_priority(): void
    {
        $html = ImageRenderer::render('<x-spa-image kind="product" :name="$name" priority />', ['name' => 'Kem dưỡng ẩm phục hồi']);

        $this->assertStringContainsString('loading="eager"', $html);
        $this->assertStringContainsString('fetchpriority="high"', $html);
        $this->assertStringContainsString('decoding="async"', $html);
        $this->assertStringContainsString('src="'.asset('images/products/kemduongam.webp').'"', $html);
    }
}
