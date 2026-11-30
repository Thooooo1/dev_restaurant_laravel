<x-layout-frontend>
    @php
        $cartKey = Auth::check() ? ('cart_' . Auth::id()) : ('cart_guest_' . session()->getId());
        $cart = $cart ?? session()->get($cartKey, []);
        $isStaff = Auth::check() && (Auth::user()->isAdmin() || Auth::user()->isEmployee());
        $tableId = session('table_id');
        $tableName = session('table_name');
        $tableFloorName = session('table_floor_name');
        $hasVerifiedTable = !$isStaff && !empty($tableId) && !empty($tableName) && (session('table_verified_' . $tableId) === true || session('is_table_order') === true);
        $diningMode = (!$isStaff && (session('dining_mode') === 'dine_in' || session('is_table_order'))) ? 'dine_in' : 'delivery';
        $isTableActive = ($diningMode === 'dine_in') && !$isStaff;
        $pricingSummary = \App\Services\PricingService::calculateCartSummary($cart, (bool) $isTableActive);
        $shippingSettings = \App\Services\PricingService::getShippingSettings();
        $cartTotal = $pricingSummary['subtotal'];
    @endphp

    <div class="bg-[#FAF8F5] min-h-screen pb-16">
        <!-- Page Breadcrumb & Header -->
        <x-page-hero 
            title="Giỏ hàng" 
            subtitle="Kiểm tra món ăn đã chọn và lựa chọn hình thức phục vụ phù hợp tại CIVILIZE Restaurant." 
            :breadcrumbs="[
                ['name' => 'Giỏ hàng', 'url' => '']
            ]" 
        />

        <div class="container mx-auto px-4 sm:px-6 lg:px-8 max-w-7xl pt-8 sm:pt-10">
            @if($isTableActive && $hasVerifiedTable)
                <div id="verified-table-banner" class="mb-6 p-4 rounded-none sm:rounded-sm bg-amber-50 border border-amber-200 flex flex-wrap items-center justify-between gap-4">
                    <div class="flex items-center gap-3">
                        <span class="w-2.5 h-2.5 rounded-full bg-[#C25E00] animate-pulse"></span>
                        <div>
                            <span class="text-xs uppercase font-bold tracking-wider text-[#C25E00]">BÀN PHỤC VỤ</span>
                            <h3 class="font-bold text-stone-900 text-sm sm:text-base">
                                {{ $tableName }}
                                @if(!empty($tableFloorName))
                                    <span class="font-normal text-stone-600 text-xs sm:text-sm">({{ $tableFloorName }})</span>
                                @endif
                            </h3>
                        </div>
                    </div>
                    <div class="flex items-center gap-2">
                        <button type="button" 
                                onclick="document.getElementById('openServiceCallBtn')?.click()"
                                class="text-xs font-bold text-white bg-[#C25E00] hover:bg-[#A34E00] px-3.5 py-1.5 rounded-none sm:rounded-sm shadow-xs transition-colors flex items-center cursor-pointer">
                            <span>Gọi phục vụ</span>
                        </button>
                        <form method="POST" action="{{ route('site.table.end') }}" class="inline">
                            @csrf
                            <button type="submit" 
                                    class="text-xs font-semibold text-rose-700 hover:text-rose-800 bg-white hover:bg-rose-50 px-3 py-1.5 rounded-none sm:rounded-sm border border-rose-200 transition-colors cursor-pointer">
                                Kết thúc gọi món
                            </button>
                        </form>
                    </div>
                </div>
            @endif

            @if(count($cart) == 0)
                <!-- 1. Hộp thông báo giỏ trống ấm cúng, tinh tế -->
                <div class="bg-white rounded-none sm:rounded-sm border border-stone-200/90 p-8 sm:p-12 text-center max-w-2xl mx-auto shadow-2xs mb-12">
                    <span class="inline-block px-3 py-1 bg-stone-100 text-stone-600 text-xs font-bold uppercase tracking-wider rounded-sm mb-3">
                        Giỏ hàng
                    </span>
                    
                    <h2 class="text-2xl sm:text-[26px] font-black font-serif text-stone-900 mb-2.5">
                        Giỏ Hàng Trống
                    </h2>
                    
                    <p class="text-stone-600 text-sm sm:text-[15px] max-w-lg mx-auto mb-7 leading-relaxed">
                        Quý khách vui lòng chọn các món ăn từ thực đơn của nhà hàng để thêm vào giỏ hàng giao tận nơi.
                    </p>
                    
                    <div class="flex flex-col sm:flex-row items-center justify-center gap-3.5">
                        <a href="{{ route('site.product.gridview') }}" 
                           class="w-full sm:w-auto inline-flex items-center justify-center px-8 py-3.5 rounded-none sm:rounded-sm bg-[#C25E00] hover:bg-[#A34E00] text-white font-bold text-sm transition-all shadow-xs">
                            <span>Khám Phá Thực Đơn</span>
                        </a>
                        <a href="{{ route('site.home') }}" 
                           class="w-full sm:w-auto inline-flex items-center justify-center px-7 py-3.5 rounded-none sm:rounded-sm bg-white hover:bg-stone-50 border border-stone-300 text-stone-800 font-bold text-sm transition-all shadow-2xs">
                            <span>Về Trang Chủ</span>
                        </a>
                    </div>
                </div>

                <!-- 2. Phần gợi ý: MÓN NGON NỔI BẬT NÊN THỬ (Xóa bỏ cảm giác trống hoác "AI hóa") -->
                @php
                    $suggestedList = $suggestedProducts ?? \App\Models\Product::where('status', 1)->take(4)->get();
                @endphp
                @if($suggestedList->isNotEmpty())
                    <div class="mb-14">
                        <div class="flex items-end justify-between mb-6 pb-3 border-b border-stone-200">
                            <div>
                                <h3 class="text-lg sm:text-xl font-bold font-serif text-stone-900">
                                    Gợi Ý Món Ngon Phải Thử Tại CIVILIZE
                                </h3>
                                <p class="text-stone-500 text-xs sm:text-sm mt-0.5">
                                    Các món ăn đặc sắc được thực khách yêu thích và gọi nhiều nhất
                                </p>
                            </div>
                            <a href="{{ route('site.product.gridview') }}" 
                               class="text-xs sm:text-sm font-bold text-[#C25E00] hover:underline flex items-center gap-1 shrink-0">
                                <span>Xem toàn bộ thực đơn</span>
                                <i class="fa-solid fa-chevron-right text-[11px]"></i>
                            </a>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
                            @foreach($suggestedList as $suggested)
                                @php
                                    $sPrice = $suggested->price_sale ?? $suggested->price_buy;
                                    $sImg = !empty($suggested->image) && file_exists(public_path('images/product/' . $suggested->image))
                                        ? asset('images/product/' . $suggested->image)
                                        : asset('images/product/20260106145148.jpg');
                                @endphp
                                <div class="bg-white rounded-none sm:rounded-sm border border-stone-200/90 overflow-hidden shadow-2xs hover:shadow-md transition-all duration-300 flex flex-col group">
                                    <a href="{{ route('site.product.detail', $suggested->slug) }}" class="relative aspect-[4/3] overflow-hidden bg-stone-100 block">
                                        <img src="{{ $sImg }}" 
                                             alt="{{ $suggested->name }}" 
                                             class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500">
                                    </a>
                                    <div class="p-4 flex flex-col justify-between flex-1">
                                        <div>
                                            <h4 class="font-bold text-stone-900 text-sm sm:text-[15px] group-hover:text-[#C25E00] transition-colors line-clamp-1 mb-1.5">
                                                <a href="{{ route('site.product.detail', $suggested->slug) }}">{{ $suggested->name }}</a>
                                            </h4>
                                            <div class="flex items-baseline gap-2 mb-3">
                                                <span class="font-bold text-stone-900 text-sm sm:text-base">
                                                    {{ number_format($sPrice, 0, ',', '.') }}₫
                                                </span>
                                                @if(!empty($suggested->price_sale) && $suggested->price_sale < $suggested->price_buy)
                                                    <span class="text-xs text-stone-400 line-through">
                                                        {{ number_format($suggested->price_buy, 0, ',', '.') }}₫
                                                    </span>
                                                @endif
                                            </div>
                                        </div>
                                        <a href="{{ route('site.addcart', ['id' => $suggested->id]) }}" 
                                           class="w-full py-2 px-3 rounded-none sm:rounded-sm bg-stone-900 hover:bg-[#C25E00] text-white font-bold text-xs uppercase tracking-wider flex items-center justify-center transition-colors cursor-pointer">
                                            <span>+ Thêm vào giỏ</span>
                                        </a>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif


            @else
                <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 items-start">
                    
                    <!-- Left Column: Service Mode Selector + Cart items table -->
                    <div class="lg:col-span-8 space-y-6">
                        <!-- Service Mode Switcher Card -->
                        <div class="bg-white rounded-none sm:rounded-sm border border-stone-200/90 p-5 sm:px-8 sm:py-6 shadow-xs">
                            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                                <div>
                                    <h2 class="font-serif text-base sm:text-lg font-bold text-stone-900 mb-1">Hình thức phục vụ</h2>
                                    <p id="cart-mode-subtitle" class="text-xs sm:text-sm text-stone-600">
                                        @if ($isTableActive)
                                            @if ($hasVerifiedTable)
                                                Phục vụ tại {{ $tableName }}@if(!empty($tableFloorName)) ({{ $tableFloorName }})@endif — Áp dụng ưu đãi giảm 10%.
                                            @else
                                                Phục vụ tại nhà hàng (giảm 10%) — Quét mã QR trên bàn để xác nhận vị trí bàn.
                                            @endif
                                        @else
                                            Giao món ăn đến địa chỉ của khách hàng.
                                        @endif
                                    </p>
                                </div>

                                <div class="inline-flex items-center p-1 bg-stone-100 border border-stone-200/80 rounded-none sm:rounded-sm gap-1 shrink-0 self-start sm:self-center">
                                    <button type="button"
                                            id="cart-mode-dinein-btn"
                                            data-dining-mode="dine_in"
                                            class="px-3.5 py-2 rounded-none sm:rounded-sm text-xs font-bold transition-all cursor-pointer whitespace-nowrap {{ $isTableActive ? 'bg-stone-900 text-white shadow-2xs' : 'text-stone-600 hover:text-stone-900' }}">
                                        Ăn tại quán (-10%)
                                    </button>
                                    <button type="button"
                                            id="cart-mode-delivery-btn"
                                            data-dining-mode="delivery"
                                            class="px-3.5 py-2 rounded-none sm:rounded-sm text-xs font-bold transition-all cursor-pointer whitespace-nowrap {{ !$isTableActive ? 'bg-stone-900 text-white shadow-2xs' : 'text-stone-600 hover:text-stone-900' }}">
                                        Giao tận nơi
                                    </button>
                                </div>
                            </div>
                        </div>

                        <!-- Dish List Card -->
                        <div class="bg-white rounded-none sm:rounded-sm border border-stone-200/90 p-5 sm:p-8 shadow-xs">
                            <div class="flex items-center justify-between pb-4 border-b border-stone-100 mb-6">
                                <h2 class="font-serif text-xl sm:text-2xl font-bold text-stone-900">
                                    Danh Sách Món Ăn (<span id="cart-heading-count">{{ count($cart) }}</span>)
                                </h2>
                                <a href="{{ route('site.product.gridview') }}" 
                                   class="text-xs font-semibold text-[#C25E00] hover:text-[#A34E00] transition-colors flex items-center">
                                    <span>+ Chọn thêm món</span>
                                </a>
                            </div>

                        <div class="divide-y divide-stone-100" id="cart-items-list">
                            @foreach ($cart as $id => $item)
                                <div class="py-4 sm:py-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4"
                                     data-cart-row="true"
                                     data-id="{{ $id }}"
                                     data-price="{{ $item['price'] }}">
                                    
                                    <!-- Dish info -->
                                    <div class="flex items-center gap-4 flex-1 min-w-0">
                                        <a href="{{ route('site.product.detail', $item['slug']) }}" class="shrink-0 w-20 h-20 rounded-none sm:rounded-sm overflow-hidden bg-stone-100 border border-stone-200/80">
                                            @php
                                                $cartItemImg = !empty($item['image']) && file_exists(public_path('images/product/' . $item['image']))
                                                    ? asset('images/product/' . $item['image'])
                                                    : asset('images/default-product.png');
                                            @endphp
                                            <img src="{{ $cartItemImg }}" 
                                                 alt="{{ $item['name'] }}" 
                                                 class="w-full h-full object-cover">
                                        </a>
                                        <div class="min-w-0 flex-1">
                                            <h3 class="font-bold text-stone-900 text-sm sm:text-base truncate hover:text-[#C25E00] transition-colors">
                                                <a href="{{ route('site.product.detail', $item['slug']) }}">{{ $item['name'] }}</a>
                                            </h3>
                                            <p class="text-xs text-stone-500 mt-0.5">
                                                Đơn giá: <span class="font-semibold text-stone-700">{{ number_format($item['price'], 0, ',', '.') }}₫</span>
                                            </p>
                                        </div>
                                    </div>

                                    <!-- Quantity stepper & line total -->
                                    <div class="flex items-center justify-between sm:justify-end gap-5 shrink-0">
                                        <!-- Stepper -->
                                        <div class="inline-flex items-center border border-stone-300 rounded-none sm:rounded-sm overflow-hidden bg-white shadow-2xs">
                                            <button type="button" 
                                                    class="w-8 h-8 flex items-center justify-center text-stone-600 hover:bg-stone-100 transition-colors text-xs font-bold btn-qty-minus cursor-pointer" 
                                                    data-id="{{ $id }}"
                                                    aria-label="Giảm số lượng">
                                                −
                                            </button>
                                            <input type="number" 
                                                   name="qty[{{ $id }}]" 
                                                   value="{{ $item['qty'] }}" 
                                                   min="1" 
                                                   class="w-12 h-8 text-center border-0 text-stone-900 font-bold text-xs focus:outline-none qty-input" 
                                                   data-id="{{ $id }}">
                                            <button type="button" 
                                                    class="w-8 h-8 flex items-center justify-center text-stone-600 hover:bg-stone-100 transition-colors text-xs font-bold btn-qty-plus cursor-pointer" 
                                                    data-id="{{ $id }}"
                                                    aria-label="Tăng số lượng">
                                                +
                                            </button>
                                        </div>

                                        <!-- Line amount -->
                                        <div class="text-right min-w-[90px]">
                                            <span class="font-bold text-stone-900 text-sm sm:text-base item-amount">
                                                {{ number_format($item['price'] * $item['qty'], 0, ',', '.') }}₫
                                            </span>
                                        </div>

                                        <!-- Remove button (Standalone POST form, never nested) -->
                                        <form action="{{ route('site.delcart', $id) }}" method="POST" class="inline">
                                            @csrf
                                            <button type="submit" 
                                                    class="w-7 h-7 rounded flex items-center justify-center text-stone-400 hover:text-rose-600 hover:bg-rose-50 text-sm font-bold transition-colors cursor-pointer" 
                                                    title="Xóa món">
                                                ×
                                            </button>
                                        </form>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                        </div>
                    </div>

                    <!-- Right Column: Order Summary & Action -->
                    <div class="lg:col-span-4 sticky top-28 space-y-5">
                        <div class="bg-white rounded-none sm:rounded-sm border border-stone-200/90 p-6 shadow-xs space-y-5">
                            <h3 class="font-serif text-lg font-bold text-stone-900 pb-3 border-b border-stone-100">
                                Tóm Tắt Đơn Hàng
                            </h3>

                            <!-- Verified Table Status inside Summary (when Dine-in + QR verified) -->
                            <div id="summary-verified-table-badge" class="{{ ($isTableActive && $hasVerifiedTable) ? '' : 'hidden' }} pb-4 border-b border-stone-100 space-y-0.5">
                                <p class="text-xs font-bold text-emerald-700">Đã xác thực bàn ăn</p>
                                <p id="summary-verified-table-name" class="font-bold text-stone-900 text-sm">
                                    {{ $tableName }}@if(!empty($tableFloorName)) – {{ $tableFloorName }}@endif
                                </p>
                                <p class="text-xs text-stone-500">Hình thức phục vụ: Ăn tại quán</p>
                            </div>

                            <div class="space-y-3 text-xs sm:text-sm">
                                <div class="flex items-center justify-between text-stone-600">
                                    <span>Tạm tính món:</span>
                                    <span id="cart-total-amount" class="font-bold text-stone-900">
                                        {{ $pricingSummary['subtotal_formatted'] }}
                                    </span>
                                </div>

                                <div id="summary-table-discount-row" class="{{ $isTableActive ? 'flex' : 'hidden' }} items-center justify-between text-emerald-700">
                                    <span>Ưu đãi tại bàn (-10%):</span>
                                    <span id="cart-table-discount" class="font-bold">
                                        -{{ number_format((int) round($pricingSummary['subtotal'] * 0.1), 0, ',', '.') }}₫
                                    </span>
                                </div>

                                <div id="summary-shipping-block" class="{{ $isTableActive ? 'hidden' : 'space-y-2' }}">
                                    @php
                                        $deliveryShippingFee = \App\Services\PricingService::calculateShippingFee($pricingSummary['subtotal']);
                                    @endphp
                                    <div class="flex items-center justify-between text-stone-600">
                                        <span>Phí giao hàng:</span>
                                        <span id="cart-shipping-fee" class="{{ $deliveryShippingFee === 0 ? 'text-emerald-700 font-semibold' : 'font-bold text-stone-900' }}">
                                            {{ $deliveryShippingFee === 0 ? 'Miễn phí (0₫)' : number_format($deliveryShippingFee, 0, ',', '.') . '₫' }}
                                        </span>
                                    </div>
                                    <p id="cart-shipping-hint" class="text-[11px] text-stone-500">
                                        @if ($deliveryShippingFee === 0)
                                            Đã đạt mức miễn phí giao hàng (đơn từ {{ number_format($shippingSettings['free_threshold'], 0, ',', '.') }}₫).
                                        @else
                                            Miễn phí giao hàng cho đơn từ {{ number_format($shippingSettings['free_threshold'], 0, ',', '.') }}₫ (thêm {{ number_format(max(0, $shippingSettings['free_threshold'] - $pricingSummary['subtotal']), 0, ',', '.') }}₫).
                                        @endif
                                    </p>
                                </div>
                            </div>

                            <!-- Grand total -->
                            <div class="pt-4 border-t border-stone-100 flex items-baseline justify-between">
                                <span id="cart-grand-total-label" class="font-bold text-sm text-stone-800">
                                    {{ $isTableActive ? 'Tổng tiền gọi món:' : 'Tổng thanh toán:' }}
                                </span>
                                <span id="cart-grand-total" class="font-serif text-2xl font-bold text-[#C25E00]">
                                    {{ $pricingSummary['total_formatted'] }}
                                </span>
                            </div>

                            <!-- Primary Action: Dine-in (with verified QR table) -->
                            <div id="action-dinein-verified" class="{{ ($isTableActive && $hasVerifiedTable) ? '' : 'hidden' }} space-y-2.5">
                                <form action="{{ route('site.updatecart') }}" method="POST" id="send-kitchen-form">
                                    @csrf
                                    <div id="send-kitchen-qty-inputs"></div>
                                    <button type="submit" 
                                            onclick="return confirm('Xác nhận gửi thực đơn cho nhân viên nhà bếp?')" 
                                            class="w-full py-3.5 rounded-none sm:rounded-sm bg-[#C25E00] hover:bg-[#A34E00] text-white font-bold text-xs sm:text-sm uppercase tracking-[0.14em] shadow-xs hover:shadow-md transition-all flex items-center justify-center cursor-pointer">
                                        <span>Xác Nhận Gọi Món</span>
                                    </button>
                                </form>
                                <p class="text-[11px] text-stone-500 text-center">
                                    Yêu cầu gọi món sẽ được chuyển đến nhân viên phục vụ.
                                </p>
                            </div>

                            <!-- Primary Action: Dine-in without verified QR table -->
                            <div id="action-dinein-need-qr" class="{{ ($isTableActive && !$hasVerifiedTable) ? '' : 'hidden' }} space-y-3">
                                <div class="p-4 rounded-none sm:rounded-sm bg-amber-50/90 border border-amber-200 space-y-1.5 text-center">
                                    <p class="text-xs sm:text-sm font-bold text-stone-900">Chưa xác định bàn ăn</p>
                                    <p class="text-xs text-stone-700 leading-relaxed">
                                        Vui lòng sử dụng camera điện thoại để quét mã QR được đặt tại bàn của quý khách.
                                    </p>
                                    <p class="text-[11px] text-stone-500 leading-relaxed">
                                        Sau khi xác thực bàn, quý khách có thể gửi yêu cầu gọi món đến nhà hàng.
                                    </p>
                                </div>
                                <button type="button" 
                                        disabled 
                                        class="w-full py-3.5 rounded-none sm:rounded-sm bg-stone-200 text-stone-400 font-bold text-xs sm:text-sm uppercase tracking-[0.14em] cursor-not-allowed">
                                    Xác Nhận Gọi Món
                                </button>
                                <div class="text-center">
                                    <button type="button" 
                                            data-dining-mode="delivery"
                                            class="text-xs font-semibold text-[#C25E00] hover:text-[#A34E00] hover:underline cursor-pointer">
                                        Chuyển sang giao hàng tận nơi
                                    </button>
                                </div>
                            </div>

                            <!-- Primary Action: Delivery -->
                            <div id="action-delivery" class="{{ !$isTableActive ? '' : 'hidden' }}">
                                @if (!Auth::check())
                                    <a href="{{ route('site.login', ['redirect' => route('site.checkoutForm')]) }}" 
                                       data-cart-checkout-link="true"
                                       class="w-full py-3.5 rounded-none sm:rounded-sm bg-[#C25E00] hover:bg-[#A34E00] text-white font-bold text-sm tracking-wide shadow-xs hover:shadow-md transition-all flex items-center justify-center text-center cursor-pointer">
                                        <span>Đăng Nhập Để Đặt Hàng</span>
                                    </a>
                                    <p class="text-[11px] text-stone-500 text-center mt-2 font-medium">
                                        Quý khách vui lòng đăng nhập để tiến hành đặt giao hàng tận nơi.
                                    </p>
                                @else
                                    <a href="{{ route('site.checkoutForm') }}" 
                                       id="proceed-checkout-btn"
                                       data-cart-checkout-link="true"
                                       class="w-full py-3.5 rounded-none sm:rounded-sm bg-[#C25E00] hover:bg-[#A34E00] text-white font-bold text-sm tracking-wide shadow-xs hover:shadow-md transition-all flex items-center justify-center text-center cursor-pointer">
                                        <span>Tiến Hành Đặt Hàng</span>
                                    </a>
                                @endif
                            </div>

                            <div class="pt-2 text-center">
                                <p class="text-xs text-stone-500 font-medium">
                                    Món ăn luôn chế biến nóng sốt • Phục vụ tận tâm
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            @endif

            <!-- Live Table Order Status Section -->
            @if(isset($tableOrder) && $tableOrder && isset($tableOrderDetails) && $tableOrderDetails->count() > 0)
                @php
                    $orderTotal = 0;
                    foreach($tableOrderDetails as $detail) {
                        $price = $detail->price ?? ($detail->product->price_sale ?? 0);
                        $orderTotal += $price * $detail->qty;
                    }
                @endphp
                <div class="mt-12 bg-white rounded-none sm:rounded-sm border border-stone-200/90 p-6 sm:p-8 shadow-xs">
                    <div class="flex items-center justify-between pb-4 border-b border-stone-100 mb-6">
                        <div>
                            <span class="text-xs uppercase font-bold tracking-wider text-[#C25E00]">TIẾN ĐỘ THỰC HIỆN</span>
                            <h3 class="font-serif text-xl sm:text-2xl font-bold text-stone-900">Món Đang Phục Vụ Tại Bàn</h3>
                        </div>
                        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-emerald-50 text-emerald-700 text-xs font-bold border border-emerald-200">
                            <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span>
                            Bếp đang xử lý
                        </span>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full text-xs sm:text-sm">
                            <thead>
                                <tr class="border-b border-stone-100 text-stone-400 uppercase tracking-wider text-[11px]">
                                    <th class="py-3 text-left font-bold">Món Ăn</th>
                                    <th class="py-3 text-center font-bold">Số Lượng</th>
                                    <th class="py-3 text-right font-bold">Đơn Giá</th>
                                    <th class="py-3 text-right font-bold">Thành Tiền</th>
                                    <th class="py-3 text-center font-bold">Trạng Thái Bếp</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-stone-100">
                                @foreach($tableOrderDetails as $detail)
                                    @php
                                        $price = $detail->price ?? ($detail->product->price_sale ?? 0);
                                        $total = $price * $detail->qty;
                                        $statusBadge = match($detail->status) {
                                            'confirmed' => ['text' => 'Đã xác nhận', 'class' => 'bg-amber-50 text-amber-700 border border-amber-200'],
                                            'cooking' => ['text' => 'Đang chế biến', 'class' => 'bg-orange-50 text-orange-700 border border-orange-200'],
                                            'served' => ['text' => 'Đã lên món', 'class' => 'bg-emerald-50 text-emerald-700 border border-emerald-200'],
                                            default => ['text' => 'Chờ xác nhận', 'class' => 'bg-stone-100 text-stone-700 border border-stone-200'],
                                        };
                                    @endphp
                                    <tr>
                                        <td class="py-3.5 text-stone-900 font-semibold">
                                            {{ $detail->product->name ?? 'N/A' }}
                                        </td>
                                        <td class="py-3.5 text-center text-stone-700 font-bold">
                                            {{ $detail->qty }}
                                        </td>
                                        <td class="py-3.5 text-right text-stone-600">
                                            {{ number_format($price, 0, ',', '.') }}₫
                                        </td>
                                        <td class="py-3.5 text-right text-stone-900 font-bold">
                                            {{ number_format($total, 0, ',', '.') }}₫
                                        </td>
                                        <td class="py-3.5 text-center">
                                            <span class="inline-block px-2.5 py-0.5 rounded text-xs font-semibold {{ $statusBadge['class'] }}">
                                                {{ $statusBadge['text'] }}
                                            </span>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot>
                                <tr class="border-t-2 border-stone-200">
                                    <td colspan="3" class="py-4 text-right font-bold text-stone-800 text-sm">Tổng cộng tại bàn:</td>
                                    <td class="py-4 text-right font-serif font-bold text-lg text-[#C25E00]">
                                        {{ number_format($orderTotal, 0, ',', '.') }}₫
                                    </td>
                                    <td></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
            @endif
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            var updateQtyUrl = @json(route('site.cart.updateQtyAjax'));
            var switchDiningModeUrl = @json(route('site.cart.switchDiningMode'));
            var csrfToken = @json(csrf_token());
            var isTableOrder = @json((bool) $isTableActive);
            var hasVerifiedTable = @json((bool) $hasVerifiedTable);
            var activeTableName = @json($tableName ?? '');
            var activeFloorName = @json($tableFloorName ?? '');
            var shippingBaseFee = @json((int) $shippingSettings['base_fee']);
            var shippingFreeThreshold = @json((int) $shippingSettings['free_threshold']);
            var syncTimers = {};
            var pendingSyncs = {};

            document.querySelectorAll('[data-dining-mode]').forEach(function (modeBtn) {
                modeBtn.addEventListener('click', function () {
                    var targetMode = modeBtn.getAttribute('data-dining-mode') === 'dine_in' ? 'dine_in' : 'delivery';
                    applyDiningModeUI(targetMode);
                    updateCartSummaryUI();

                    fetch(switchDiningModeUrl, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': csrfToken,
                            'X-Requested-With': 'XMLHttpRequest'
                        },
                        body: JSON.stringify({ mode: targetMode })
                    })
                    .then(function (res) { return res.ok ? res.json() : null; })
                    .then(function (data) {
                        if (!data || !data.success) return;
                        if (data.dining_mode === 'delivery') {
                            hasVerifiedTable = false;
                            activeTableName = '';
                            activeFloorName = '';
                        } else if (data.table_name) {
                            activeTableName = data.table_name;
                            activeFloorName = data.floor_name || '';
                        }
                        applyDiningModeUI(data.dining_mode === 'dine_in' ? 'dine_in' : 'delivery');
                        renderServerSummary(data);
                    })
                    .catch(function () {});
                });
            });

            function applyDiningModeUI(mode) {
                isTableOrder = (mode === 'dine_in');

                var dineInBtn = document.getElementById('cart-mode-dinein-btn');
                var deliveryBtn = document.getElementById('cart-mode-delivery-btn');
                var activeCls = 'px-3.5 py-2 rounded-none sm:rounded-sm text-xs font-bold transition-all cursor-pointer whitespace-nowrap bg-stone-900 text-white shadow-2xs';
                var inactiveCls = 'px-3.5 py-2 rounded-none sm:rounded-sm text-xs font-bold transition-all cursor-pointer whitespace-nowrap text-stone-600 hover:text-stone-900';

                if (dineInBtn) dineInBtn.className = isTableOrder ? activeCls : inactiveCls;
                if (deliveryBtn) deliveryBtn.className = !isTableOrder ? activeCls : inactiveCls;

                var subtitleEl = document.getElementById('cart-mode-subtitle');
                if (subtitleEl) {
                    if (isTableOrder) {
                        if (hasVerifiedTable && activeTableName) {
                            subtitleEl.textContent = 'Phục vụ tại ' + activeTableName + (activeFloorName ? ' (' + activeFloorName + ')' : '') + ' — Áp dụng ưu đãi giảm 10%.';
                        } else {
                            subtitleEl.textContent = 'Phục vụ tại nhà hàng (giảm 10%) — Quét mã QR trên bàn để xác nhận vị trí bàn.';
                        }
                    } else {
                        subtitleEl.textContent = 'Giao món ăn đến địa chỉ của khách hàng.';
                    }
                }

                var verifiedBadge = document.getElementById('summary-verified-table-badge');
                if (verifiedBadge) {
                    verifiedBadge.classList.toggle('hidden', !(isTableOrder && hasVerifiedTable));
                }

                var grandTotalLabel = document.getElementById('cart-grand-total-label');
                if (grandTotalLabel) {
                    grandTotalLabel.textContent = isTableOrder ? 'Tổng tiền gọi món:' : 'Tổng thanh toán:';
                }

                var discountRow = document.getElementById('summary-table-discount-row');
                var shippingBlock = document.getElementById('summary-shipping-block');
                if (discountRow) {
                    discountRow.classList.toggle('hidden', !isTableOrder);
                    discountRow.classList.toggle('flex', isTableOrder);
                }
                if (shippingBlock) {
                    shippingBlock.classList.toggle('hidden', isTableOrder);
                }

                var verifiedAction = document.getElementById('action-dinein-verified');
                var needQrAction = document.getElementById('action-dinein-need-qr');
                var deliveryAction = document.getElementById('action-delivery');
                if (verifiedAction) verifiedAction.classList.toggle('hidden', !(isTableOrder && hasVerifiedTable));
                if (needQrAction) needQrAction.classList.toggle('hidden', !(isTableOrder && !hasVerifiedTable));
                if (deliveryAction) deliveryAction.classList.toggle('hidden', isTableOrder);

                var tableBanner = document.getElementById('verified-table-banner');
                if (tableBanner) {
                    tableBanner.classList.toggle('hidden', !(isTableOrder && hasVerifiedTable));
                }
            }

            document.addEventListener('click', function (event) {
                var minusButton = event.target.closest('.btn-qty-minus');
                var plusButton = event.target.closest('.btn-qty-plus');
                if (!minusButton && !plusButton) return;

                var button = minusButton || plusButton;
                var input = button.parentElement.querySelector('.qty-input');
                if (!input) return;

                var current = parseInt(input.value, 10);
                if (isNaN(current) || current < 1) current = 1;
                current = plusButton ? current + 1 : Math.max(current - 1, 1);
                input.value = current;

                applyRowUpdate(button.closest('[data-cart-row="true"]'), current);
            });

            document.addEventListener('change', function (event) {
                var input = event.target.closest('.qty-input');
                if (!input) return;

                var qty = parseInt(input.value, 10);
                if (isNaN(qty) || qty < 1) qty = 1;
                input.value = qty;

                applyRowUpdate(input.closest('[data-cart-row="true"]'), qty);
            });

            var kitchenForm = document.getElementById('send-kitchen-form');
            if (kitchenForm) {
                kitchenForm.addEventListener('submit', function () {
                    var container = document.getElementById('send-kitchen-qty-inputs');
                    if (!container) return;
                    container.innerHTML = '';
                    document.querySelectorAll('[data-cart-row="true"]').forEach(function (row) {
                        var id = row.getAttribute('data-id');
                        var input = row.querySelector('.qty-input');
                        if (!id || !input) return;
                        var hidden = document.createElement('input');
                        hidden.type = 'hidden';
                        hidden.name = 'qty[' + id + ']';
                        hidden.value = Math.max(1, parseInt(input.value, 10) || 1);
                        container.appendChild(hidden);
                    });
                });
            }

            document.querySelectorAll('[data-cart-checkout-link="true"]').forEach(function (link) {
                link.addEventListener('click', function (event) {
                    flushTimersNow();
                    var pending = Object.values(pendingSyncs);
                    if (pending.length === 0) return;
                    event.preventDefault();
                    var targetHref = link.getAttribute('href');
                    Promise.all(pending).finally(function () {
                        window.location.href = targetHref;
                    });
                });
            });

            function applyRowUpdate(row, qty) {
                if (!row) return;
                var itemId = row.getAttribute('data-id');
                var price = parseInt(row.getAttribute('data-price'), 10) || 0;
                var amountElement = row.querySelector('.item-amount');
                if (amountElement) {
                    amountElement.textContent = formatCurrency(price * qty) + '₫';
                }

                updateCartSummaryUI();
                scheduleServerSync(itemId, qty);
            }

            function sendSyncRequest(itemId, qty) {
                var req = fetch(updateQtyUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    body: JSON.stringify({ id: itemId, qty: qty })
                })
                .then(function (res) { return res.ok ? res.json() : null; })
                .then(function (data) {
                    if (!data || !data.success) return;
                    renderServerSummary(data);
                })
                .catch(function () {})
                .finally(function () {
                    delete pendingSyncs[itemId];
                });

                pendingSyncs[itemId] = req;
                return req;
            }

            function flushTimersNow() {
                Object.keys(syncTimers).forEach(function (itemId) {
                    clearTimeout(syncTimers[itemId]);
                    delete syncTimers[itemId];
                    var row = document.querySelector('[data-cart-row="true"][data-id="' + itemId + '"]');
                    var input = row ? row.querySelector('.qty-input') : null;
                    if (input) {
                        var qty = Math.max(1, parseInt(input.value, 10) || 1);
                        sendSyncRequest(itemId, qty);
                    }
                });
            }

            function scheduleServerSync(itemId, qty) {
                if (!itemId) return;
                if (syncTimers[itemId]) {
                    clearTimeout(syncTimers[itemId]);
                }
                syncTimers[itemId] = setTimeout(function () {
                    delete syncTimers[itemId];
                    sendSyncRequest(itemId, qty);
                }, 150);
            }

            function updateCartSummaryUI() {
                var rows = document.querySelectorAll('[data-cart-row="true"]');
                var subtotal = 0;
                var totalQty = 0;

                rows.forEach(function (row) {
                    var price = parseInt(row.getAttribute('data-price'), 10) || 0;
                    var input = row.querySelector('.qty-input');
                    if (!input) return;
                    var qty = parseInt(input.value, 10);
                    if (isNaN(qty) || qty < 1) qty = 1;
                    subtotal += price * qty;
                    totalQty += qty;
                });

                var discount = isTableOrder ? Math.round(subtotal * 0.1) : 0;
                var shippingFee = isTableOrder ? 0 : (subtotal >= shippingFreeThreshold ? 0 : shippingBaseFee);
                var grandTotal = Math.max(0, subtotal - discount + shippingFee);

                applySummaryValues(subtotal, discount, shippingFee, grandTotal, totalQty);
            }

            function renderServerSummary(data) {
                applySummaryValues(
                    Number(data.subtotal || 0),
                    Number(data.discount_amount || 0),
                    Number(data.shipping_fee || 0),
                    Number(data.total || 0),
                    Number(data.count || 0)
                );
            }

            function applySummaryValues(subtotal, discount, shippingFee, grandTotal, totalQty) {
                var subtotalEl = document.getElementById('cart-total-amount');
                if (subtotalEl) subtotalEl.textContent = formatCurrency(subtotal) + '₫';

                var discountEl = document.getElementById('cart-table-discount');
                if (discountEl) discountEl.textContent = '-' + formatCurrency(discount) + '₫';

                var shippingEl = document.getElementById('cart-shipping-fee');
                var shippingHintEl = document.getElementById('cart-shipping-hint');
                if (shippingEl) {
                    if (shippingFee === 0) {
                        shippingEl.textContent = 'Miễn phí (0₫)';
                        shippingEl.className = 'text-emerald-700 font-semibold';
                    } else {
                        shippingEl.textContent = formatCurrency(shippingFee) + '₫';
                        shippingEl.className = 'font-bold text-stone-900';
                    }
                }
                if (shippingHintEl) {
                    if (shippingFee === 0) {
                        shippingHintEl.textContent = 'Đã đạt mức miễn phí giao hàng (đơn từ ' + formatCurrency(shippingFreeThreshold) + '₫).';
                    } else {
                        var missing = Math.max(0, shippingFreeThreshold - subtotal);
                        shippingHintEl.textContent = 'Miễn phí giao hàng cho đơn từ ' + formatCurrency(shippingFreeThreshold) + '₫ (thêm ' + formatCurrency(missing) + '₫).';
                    }
                }

                var grandTotalEl = document.getElementById('cart-grand-total');
                if (grandTotalEl) grandTotalEl.textContent = formatCurrency(grandTotal) + '₫';

                document.querySelectorAll('.global-cart-badge').forEach(function (badge) {
                    badge.textContent = totalQty;
                });
            }

            function formatCurrency(value) {
                if (typeof Intl !== 'undefined' && Intl.NumberFormat) {
                    return new Intl.NumberFormat('vi-VN').format(value);
                }
                return value.toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.');
            }
        });
    </script>
</x-layout-frontend>
