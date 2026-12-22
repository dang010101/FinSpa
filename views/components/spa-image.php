<?php extract(['name' => '', 'kind' => 'service', 'path' => null, 'priority' => false], EXTR_SKIP); ?>
<?php
$normalized = mb_strtolower(trim($name)); //đổi toàn bộ sang chữ thường và loại bỏ khoảng trắng đầu cuối để chuẩn hóa tên sản phẩm/dịch vụ
$productAssets = [
    'dầu gội thảo mộc' => 'daugoithaomoc',
    'kem dưỡng ẩm phục hồi' => 'kemduongam',
    'sữa rửa mặt dịu nhẹ' => 'suaruamat',
    'tinh chất vitamin c' => 'tinhchatvitamin',
    'ủ tóc phục hồi' => 'utoc',
    'xịt dưỡng da ban ngày' => 'xitduongda',
];
//$productAsset = $kind === 'product' && ! $path ? ($productAssets[$normalized] ?? null) : null;
if ($kind === 'product' && ! $path) {
    // Nếu là sản phẩm VÀ chưa có ảnh upload:
    // Tra tên trong mảng $productAssets, có thì lấy tên file, không có thì lấy null
    $productAsset = $productAssets[$normalized] ?? null;
} else {
    // Không phải sản phẩm, hoặc đã upload ảnh rồi -> không dùng ảnh mẫu
    $productAsset = null;
}
$image = match (true) { //Kiểm tra nhiều điều kiện để xác định loại hình ảnh cần hiển thị
    $kind === 'product' => 'skincare',
    $kind === 'package' => 'ritual',
    $kind === 'service' && $normalized === 'chăm sóc da chuyên sâu' => 'chuyensau',
    $kind === 'service' && $normalized === 'chăm sóc da mụn' => 'damun',
    $kind === 'service' && $normalized === 'massage toàn thân' => 'toanthan',
    $kind === 'service' && $normalized === 'gội đầu dưỡng sinh' => 'duongsinh',
    str_contains($normalized, 'gội') => 'hair-wash',
    str_contains($normalized, 'vai'), str_contains($normalized, 'massage') && ! str_contains($normalized, 'mặt') => 'massage',
    default => 'facial',
};
$alt = ['skincare' => 'Ảnh minh họa mỹ phẩm không nhãn trên nền đá ivory', 'ritual' => 'Ảnh minh họa khăn, tinh dầu và đá massage', 'hair-wash' => 'Ảnh minh họa buổi gội đầu thư giãn', 'massage' => 'Ảnh minh họa thao tác massage thư giãn', 'facial' => 'Ảnh minh họa chăm sóc da mặt'];
$alt['chuyensau'] = 'Chăm sóc da chuyên sâu';
$alt['damun'] = 'Chăm sóc da mụn';
$alt['toanthan'] = 'Massage toàn thân';
$alt['duongsinh'] = 'Gội đầu dưỡng sinh';
$src = $productAsset ? asset('images/products/' . $productAsset . '.webp') : ($path ? asset('storage/' . $path) : asset('images/spa/' . $image . '.webp'));
$classes = $productAsset ? ['spa-photo', 'spa-photo-square'] : ['spa-photo'];
?>
<img <?= $attributes->class($classes) ?> src="<?= e($src) ?>" <?php if ($productAsset): ?> srcset="<?= e(asset('images/products/' . $productAsset . '-400.webp')) ?> 400w, <?= e($src) ?> 800w" sizes="(min-width: 992px) 33vw, (min-width: 576px) 50vw, 100vw" <?php endif; ?> alt="<?= e($productAsset || $path ? $name : $alt[$image]) ?>" width="800" height="<?= e($productAsset ? 800 : 520) ?>" loading="<?= e($priority ? 'eager' : 'lazy') ?>" decoding="async" <?php if ($priority): ?> fetchpriority="high" <?php endif; ?>>