<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <title><?= $sections['title'] ??  'FinSpa — Quản trị' ?></title>
    <link rel="icon" type="image/svg+xml" href="<?= e(asset('images/brand/finspa-mark.svg')) ?>">
    <?= frontend_assets() ?>
    
</head>
<body>
    <?php 
        $policy = (new \App\Policies\OperationsPolicy());
        $user = auth()->user();
        $can = fn (string $ability, ?string $resource = null): bool => $policy->allows($user, $ability, $resource);
        $isKind = fn (string ...$kinds): bool => request()->routeIs('ops.catalog*') && in_array(request()->route('kind'), $kinds, true);
        $catalogTypes = \App\Services\Spa\CatalogService::TYPES;
        $canCatalog = fn (string $kind): bool => $kind === 'khach-hang' ? $can('customer.read', $kind) : $can('catalog.read', $kind);
        $catalogGroups = [
            'Khách và bán hàng' => ['khach-hang', 'dich-vu', 'san-pham', 'khuyen-mai', 'danh-muc-dich-vu', 'danh-muc-san-pham'],
            'Lịch và nhân sự' => ['nhan-vien', 'gio-hoat-dong', 'ca-lam-viec', 'lich-lam-viec'],
        ];
        $catalogIcons = [
            'khach-hang' => 'users',
            'dich-vu' => 'sparkles',
            'loai-the' => 'layers',
            'san-pham' => 'bag',
            'khuyen-mai' => 'tag',
            'danh-muc-dich-vu' => 'folder',
            'danh-muc-san-pham' => 'folder',
            'nhan-vien' => 'user',
            'gio-hoat-dong' => 'clock',
            'ca-lam-viec' => 'repeat',
            'lich-lam-viec' => 'calendar-check',
        ];
        $navIcons = [
            'dashboard' => '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>',
            'calendar' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M8 3v4M16 3v4M3 10h18"/>',
            'user-plus' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M19 8v6M22 11h-6"/>',
            'ticket' => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 10h18M7 15h4"/>',
            'receipt' => '<path d="M6 3h12v18l-3-2-3 2-3-2-3 2V3Z"/><path d="M9 8h6M9 12h6"/>',
            'box' => '<path d="m21 8-9-5-9 5 9 5 9-5Z"/><path d="M3 8v8l9 5 9-5V8"/><path d="M12 13v8"/>',
            'chart' => '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
            'history' => '<path d="M3 12a9 9 0 1 0 3-6.7"/><path d="M3 4v5h5"/><path d="M12 8v5l3 2"/>',
            'users' => '<path d="M17 21v-2a4 4 0 0 0-4-4H7a4 4 0 0 0-4 4v2"/><circle cx="10" cy="7" r="4"/><path d="M21 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
            'sparkles' => '<path d="M12 3l1.8 5.2L19 10l-5.2 1.8L12 17l-1.8-5.2L5 10l5.2-1.8L12 3Z"/><path d="M19 16l.8 2.2L22 19l-2.2.8L19 22l-.8-2.2L16 19l2.2-.8L19 16Z"/>',
            'layers' => '<path d="m12 3 9 5-9 5-9-5 9-5Z"/><path d="m3 13 9 5 9-5"/>',
            'bag' => '<path d="M6 7h12l1 14H5L6 7Z"/><path d="M9 7a3 3 0 0 1 6 0"/>',
            'tag' => '<path d="M20.6 13.6 12 22.2 1.8 12V2h10l8.8 8.8a2 2 0 0 1 0 2.8Z"/><circle cx="7" cy="7" r="1.2"/>',
            'folder' => '<path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V7Z"/>',
            'user' => '<path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
            'award' => '<circle cx="12" cy="9" r="5"/><path d="m9 14-2 7 5-3 5 3-2-7"/>',
            'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
            'repeat' => '<path d="m17 2 4 4-4 4"/><path d="M3 11V9a4 4 0 0 1 4-4h14"/><path d="m7 22-4-4 4-4"/><path d="M21 13v2a4 4 0 0 1-4 4H3"/>',
            'calendar-check' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M8 3v4M16 3v4M3 10h18M9 15l2 2 4-4"/>',
            'message' => '<path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5Z"/>',
            'qr' => '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><path d="M14 14h3v3h-3zM19 14h2v2M14 19h2v2M18 19h3v2"/>',
            'dot' => '<circle cx="12" cy="12" r="2"/>',
        ];
        $navIcon = static function (string $name) use ($navIcons): string {
            $paths = $navIcons[$name] ?? $navIcons['dot'];

            return '<svg class="admin-nav-icon" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">'.$paths.'</svg>';
        };
        $operationLinks = [
            [
                'href' => route('admin.dashboard'),
                'icon' => 'dashboard',
                'label' => 'Tổng quan',
                'active' => request()->routeIs('admin.dashboard'),
            ],
        ];

        if ($can('booking.read')) {
            $operationLinks[] = [
                'href' => route('ops.bookings'),
                'icon' => 'calendar',
                'label' => 'Lịch hẹn',
                'active' => request()->routeIs('ops.bookings') || request()->routeIs('ops.booking') || request()->routeIs('ops.booking.edit'),
            ];
        }
        if ($can('booking.reception')) {
            $operationLinks[] = [
                'href' => route('ops.booking.create'),
                'icon' => 'user-plus',
                'label' => 'Tiếp nhận tại quầy',
                'active' => request()->routeIs('ops.booking.create'),
            ];
        }
        if ($can('card.read')) {
            $isManager = $can('manager');
            $isMoney = $can('money');
            $cardActive = request()->routeIs('ops.card*') || $isKind('loai-the');
            $cardChildren = [];

            if ($canCatalog('loai-the')) {
                $cardChildren[] = [
                    'href' => route('ops.catalog', ['kind' => 'loai-the']),
                    'icon' => $catalogIcons['loai-the'],
                    'label' => 'Danh mục loại thẻ',
                    'description' => 'Thẻ chuyên biệt, combo, giá và số buổi',
                    'active' => $isKind('loai-the'),
                ];
            }
            $cardChildren[] = [
                'href' => route('ops.cards'),
                'icon' => 'ticket',
                'label' => 'Thẻ đã cấp',
                'description' => $isMoney ? 'Bán, cấp thẻ và tra cứu thẻ khách hàng' : 'Tra cứu thẻ được phân công',
                'active' => request()->routeIs('ops.cards') || request()->routeIs('ops.card'),
            ];
            if ($isMoney) {
                $cardChildren[] = [
                    'href' => route('ops.card.usages'),
                    'icon' => 'history',
                    'label' => 'Lịch sử sử dụng',
                    'description' => 'Theo dõi số buổi đã dùng và còn lại',
                    'active' => request()->routeIs('ops.card.usages'),
                ];
                $cardChildren[] = [
                    'href' => route('ops.card.requests'),
                    'icon' => 'calendar-check',
                    'label' => 'Yêu cầu gia hạn',
                    'description' => $isManager ? 'Tiếp nhận, duyệt, từ chối' : 'Tiếp nhận',
                    'active' => request()->routeIs('ops.card.requests'),
                ];
                $cardChildren[] = [
                    'href' => route('ops.card.adjustments'),
                    'icon' => 'repeat',
                    'label' => 'Lịch sử điều chỉnh',
                    'description' => $isManager ? 'Duyệt hoàn lượt, thu hồi và tra cứu điều chỉnh' : 'Yêu cầu hoàn lượt và tra cứu điều chỉnh',
                    'active' => request()->routeIs('ops.card.adjustments'),
                ];
            }

            $operationLinks[] = [
                'href' => route('ops.cards'),
                'icon' => 'ticket',
                'label' => 'Thẻ liệu trình',
                'active' => $cardActive,
                'collapse' => 'adminCardMenu',
                'children' => $cardChildren,
            ];
        }
        if ($can('money')) {
            $operationLinks[] = [
                'href' => route('ops.invoices'),
                'icon' => 'receipt',
                'label' => 'Hóa đơn',
                'active' => request()->routeIs('ops.invoice*'),
            ];
        }
        if ($can('report')) {
            $inventoryActive = request()->routeIs('ops.inventory*');
            $receiptActive = request()->routeIs('ops.receipt*');
            $operationLinks[] = [
                'href' => route('ops.inventory'),
                'icon' => 'box',
                'label' => 'Kho mỹ phẩm',
                'active' => $inventoryActive || $receiptActive,
                'collapse' => 'adminInventoryMenu',
                'children' => [
                    [
                        'href' => route('ops.inventory'),
                        'icon' => 'box',
                        'label' => 'Tồn kho',
                        'description' => 'Theo dõi tồn kho, xuất hư hỏng và kiểm kê',
                        'active' => $inventoryActive,
                    ],
                    [
                        'href' => route('ops.receipts'),
                        'icon' => 'receipt',
                        'label' => 'Phiếu nhập hàng',
                        'description' => $can('manager') ? 'Quản lý phiếu nhập và nhà cung cấp' : 'Theo dõi phiếu nhập và nhà cung cấp',
                        'active' => $receiptActive,
                    ],
                ],
            ];
            $operationLinks[] = [
                'href' => route('ops.report'),
                'icon' => 'chart',
                'label' => 'Báo cáo',
                'active' => request()->routeIs('ops.report'),
            ];
        }

        $catalogSections = [];

        foreach ($catalogGroups as $groupLabel => $kinds) {
            $links = [];

            foreach ($kinds as $kind) {
                if (isset($catalogTypes[$kind]) && $canCatalog($kind)) {
                    $links[] = [
                        'href' => route('ops.catalog', ['kind' => $kind]),
                        'icon' => $catalogIcons[$kind] ?? 'dot',
                        'label' => $catalogTypes[$kind][2],
                        'active' => $isKind($kind),
                    ];
                }
            }

            if ($links !== []) {
                $catalogSections[$groupLabel] = $links;
            }
        }

        if ($can('manager')) {
            $catalogSections['Khách và bán hàng'][] = [
                'href' => route('ops.contact'),
                'icon' => 'message',
                'label' => 'Kênh liên hệ',
                'active' => request()->routeIs('ops.contact*'),
            ];
            $catalogSections['Khách và bán hàng'][] = [
                'href' => route('ops.sepay'),
                'icon' => 'qr',
                'label' => 'Thanh toán VietQR',
                'active' => request()->routeIs('ops.sepay*'),
            ];
        }

        $today = \App\Support\Time::now('Asia/Ho_Chi_Minh');
    ?>

    <a class="visually-hidden-focusable position-absolute top-0 start-0 z-3 m-2 btn btn-sm btn-primary" href="#admin-content">Bỏ qua điều hướng</a>

    <div class="admin-shell d-flex flex-column flex-lg-row">
        <aside id="adminSidebar" class="admin-sidebar collapse d-lg-flex flex-column gap-4" aria-label="Điều hướng quản trị">
            <div class="d-flex align-items-center justify-content-between gap-2">
                <a class="d-flex align-items-center gap-2" href="<?= e(route('admin.dashboard')) ?>">
                    <span><?php component('brand-logo', ['inverse'=>true,'tagline'=>false]); ?><small class="sidebar-role d-block mt-1"><?= e($user->roleLabel()) ?></small></span>
                </a>
                <button class="btn btn-outline-light btn-sm d-lg-none" type="button" data-bs-toggle="collapse" data-bs-target="#adminSidebar" aria-controls="adminSidebar" aria-expanded="true" aria-label="Đóng menu">Đóng</button>
            </div>

            <nav class="nav flex-column gap-1" aria-label="Vận hành">
                <p class="sidebar-role mb-2">Vận hành</p>
                <?php $parentLoop5=$loop??null; $index5=-1; foreach($operationLinks as $link): $loop=(object)["index"=>++$index5]; ?>
                    <?php if(!empty($link['children'])): ?>
                        <button class="nav-link card-menu-toggle d-flex align-items-center gap-2 w-100 text-start text-white <?= e($link['active'] ? 'active' : '') ?>" type="button" data-bs-toggle="collapse" data-bs-target="#<?= e($link['collapse']) ?>" aria-expanded="<?= $link['active'] ? 'true' : 'false' ?>" aria-controls="<?= e($link['collapse']) ?>">
                            <?= $navIcon($link['icon']) ?>
                            <span class="flex-grow-1"><?= e($link['label']) ?></span><svg class="card-menu-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
                        </button>
                        <div id="<?= e($link['collapse']) ?>" class="collapse <?= $link['active'] ? 'show' : '' ?>">
                            <div class="nav flex-column gap-1 ps-3 mt-1">
                                <?php $parentLoopCard=$loop??null; $indexCard=-1; foreach($link['children'] as $child): $loop=(object)["index"=>++$indexCard]; ?>
                                    <a class="nav-link small d-flex align-items-start gap-2 <?= e($child['active'] ? 'active' : '') ?>" href="<?= e($child['href']) ?>" <?php if($child['active']): ?> aria-current="page" <?php endif; ?>>
                                        <?= $navIcon($child['icon']) ?>
                                        <span class="flex-grow-1">
                                            <span class="d-block"><?= e($child['label']) ?></span>
                                            <span class="d-block card-menu-description"><?= e($child['description']) ?></span>
                                        </span>
                                    </a>
                                <?php endforeach; $loop=$parentLoopCard; ?>
                            </div>
                        </div>
                    <?php else: ?>
                        <a class="nav-link d-flex align-items-center gap-2 <?= e($link['active'] ? 'active' : '') ?>" href="<?= e($link['href']) ?>" <?php if($link['active']): ?> aria-current="page" <?php endif; ?>>
                            <?= $navIcon($link['icon']) ?>
                            <span><?= e($link['label']) ?></span>
                        </a>
                    <?php endif; ?>
                <?php endforeach; $loop=$parentLoop5; ?>
            </nav>

            <?php $parentLoop6=$loop??null; $index6=-1; foreach($catalogSections as $groupLabel => $links): $loop=(object)["index"=>++$index6]; ?>
                <nav class="nav flex-column gap-1" aria-label="<?= e($groupLabel) ?>">
                    <p class="sidebar-role mb-2"><?= e($groupLabel) ?></p>
                    <?php $parentLoop7=$loop??null; $index7=-1; foreach($links as $link): $loop=(object)["index"=>++$index7]; ?>
                        <a class="nav-link d-flex align-items-center gap-2 small <?= e($link['active'] ? 'active' : '') ?>" href="<?= e($link['href']) ?>" <?php if($link['active']): ?> aria-current="page" <?php endif; ?>>
                            <?= $navIcon($link['icon']) ?>
                            <span><?= e($link['label']) ?></span>
                        </a>
                    <?php endforeach; $loop=$parentLoop7; ?>
                </nav>
            <?php endforeach; $loop=$parentLoop6; ?>

            <div class="mt-auto pt-3 border-top border-light border-opacity-25">
                <div class="small text-white mb-1"><?= e($user->ho_ten) ?></div>
                <div class="small sidebar-role mb-2"><?= e($user->roleLabel()) ?></div>
                <a class="btn btn-outline-light btn-sm w-100 mb-2" href="<?= e(route('public.booking')) ?>">Trang đặt lịch công khai</a>
                <form method="POST" action="<?= e(route('logout')) ?>">
                    <?= csrf_field() ?>
                    <button class="btn btn-outline-light btn-sm w-100" type="submit">Đăng xuất</button>
                </form>
            </div>
        </aside>

        <div class="flex-grow-1 min-w-0">
            <header class="admin-topbar border-bottom bg-white">
                <div class="container-fluid px-3 px-lg-4 py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div class="d-flex align-items-center gap-3">
                        <button class="btn btn-outline-secondary btn-sm d-lg-none" type="button" data-bs-toggle="collapse" data-bs-target="#adminSidebar" aria-controls="adminSidebar" aria-expanded="false" aria-label="Mở menu">Menu</button>
                        <div>
                            <div class="section-kicker">Không gian quản trị · <?= e($today->format('d/m/Y')) ?></div>
                            <h1 class="h4 mb-0"><?= $sections['heading'] ??  'Tổng quan' ?></h1>
                        </div>
                    </div>
                    <div class="text-end small">
                        <div class="fw-semibold"><?= e($user->ho_ten) ?></div>
                        <div class="text-secondary"><?= e($user->roleLabel()) ?></div>
                    </div>
                </div>
            </header>

            <main id="admin-content" class="container-fluid px-3 px-lg-4 py-4" tabindex="-1">
                <?php if(session('status')): ?>
                    <div class="alert alert-success" role="status"><?= e(session('status')) ?></div>
                <?php endif; ?>

                <?php if($errors->any()): ?>
                    <div class="alert alert-danger" role="alert">
                        <div class="fw-semibold mb-1">Vui lòng kiểm tra lại thông tin.</div>
                        <ul class="mb-0 ps-3">
                            <?php $parentLoop9=$loop??null; $index9=-1; foreach($errors->all() as $error): $loop=(object)["index"=>++$index9]; ?>
                                <li><?= e($error) ?></li>
                            <?php endforeach; $loop=$parentLoop9; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <?= $sections['content'] ?? '' ?>
            </main>
        </div>
    </div>
    <script type="application/json" id="spa-validation-errors"><?= json_html($errors->messages()) ?></script>
    
</body>
</html>
