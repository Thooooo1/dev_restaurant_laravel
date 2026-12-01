<x-layout-frontend>
    @php
        $orderStatus = (int) $order->status;
        $isDineIn = $order->isDineIn();
        $isPaid = $order->isPaid();
        $isPrepaidOnline = $order->isPrepaidOnlinePayment();
        $isUnpaidPrepaid = !$isDineIn
            && $isPrepaidOnline
            && !$isPaid
            && $orderStatus === \App\Enums\OrderStatus::PENDING
            && $order->payment_status !== \App\Models\Order::PAYMENT_REFUNDED;

        $delivStatus = $order->delivery_status ?? \App\Models\Order::DELIVERY_WAITING;

        // Tính toán tổng tiền và phụ phí / ưu đãi đồng bộ theo kênh
        $rawSubtotal = $orderDetails ? (int) $orderDetails->sum('amount') : 0;
        $activeSubtotal = $orderDetails
            ? (int) $orderDetails->where('status', '!=', 'cancelled')->sum('amount')
            : 0;
        $itemsSubtotal = ($orderStatus === \App\Enums\OrderStatus::CANCELLED || $activeSubtotal === 0)
            ? $rawSubtotal
            : $activeSubtotal;

        $finalTotal = (int) ($order->total_price > 0 ? $order->total_price : $itemsSubtotal);
        $shippingFee = (!$isDineIn && $finalTotal > $itemsSubtotal) ? ($finalTotal - $itemsSubtotal) : 0;
        $discountAmount = ($isDineIn && $finalTotal < $itemsSubtotal) ? ($itemsSubtotal - $finalTotal) : 0;

        // Xác định cấu hình trạng thái thống nhất với nghiệp vụ
        if ($orderStatus === \App\Enums\OrderStatus::CANCELLED) {
            $statusConfig = [
                'label' => 'Đã hủy',
                'bg' => 'bg-rose-50',
                'text' => 'text-rose-700',
                'border' => 'border-rose-200',
                'dot' => 'bg-rose-500',
                'desc' => 'Đơn hàng đã bị hủy.',
            ];
        } elseif ($isDineIn) {
            $statusConfig = match ($orderStatus) {
                \App\Enums\OrderStatus::PENDING => [
                    'label' => 'Chờ xác nhận',
                    'bg' => 'bg-amber-50',
                    'text' => 'text-amber-700',
                    'border' => 'border-amber-200',
                    'dot' => 'bg-amber-500',
                    'desc' => 'Yêu cầu gọi món tại bàn đang chờ nhân viên tiếp nhận.',
                ],
                \App\Enums\OrderStatus::PROCESSING => [
                    'label' => $isPaid ? 'Đã thanh toán' : 'Đang phục vụ',
                    'bg' => 'bg-orange-50',
                    'text' => 'text-orange-700',
                    'border' => 'border-orange-200',
                    'dot' => 'bg-orange-500 animate-pulse',
                    'desc' => 'Bếp đang chế biến món ăn và phục vụ tại bàn.',
                ],
                default => [
                    'label' => 'Hoàn tất dùng bữa',
                    'bg' => 'bg-emerald-50',
                    'text' => 'text-emerald-700',
                    'border' => 'border-emerald-200',
                    'dot' => 'bg-emerald-500',
                    'desc' => 'Cảm ơn quý khách đã dùng bữa tại CIVILIZE.',
                ],
            };
        } else {
            // Đơn hàng giao tận nơi / mang về
            if ($isUnpaidPrepaid) {
                $statusConfig = [
                    'label' => 'Chờ thanh toán',
                    'bg' => 'bg-amber-50',
                    'text' => 'text-[#C25E00]',
                    'border' => 'border-amber-200',
                    'dot' => 'bg-[#C25E00] animate-pulse',
                    'desc' => 'Vui lòng hoàn tất thanh toán để nhà hàng xác nhận và chuẩn bị đơn hàng.',
                ];
            } elseif ($delivStatus === \App\Models\Order::DELIVERY_FAILED) {
                $statusConfig = [
                    'label' => 'Giao hàng thất bại',
                    'bg' => 'bg-rose-50',
                    'text' => 'text-rose-700',
                    'border' => 'border-rose-200',
                    'dot' => 'bg-rose-500',
                    'desc' => $order->delivery_note ?: 'Nhân viên giao hàng không liên lạc được với người nhận.',
                ];
            } elseif ($orderStatus === \App\Enums\OrderStatus::COMPLETED || $delivStatus === \App\Models\Order::DELIVERY_DELIVERED) {
                $statusConfig = [
                    'label' => 'Giao hàng thành công',
                    'bg' => 'bg-emerald-50',
                    'text' => 'text-emerald-700',
                    'border' => 'border-emerald-200',
                    'dot' => 'bg-emerald-500',
                    'desc' => 'Đơn hàng đã được giao thành công. Chúc quý khách ngon miệng!',
                ];
            } elseif ($delivStatus === \App\Models\Order::DELIVERY_DELIVERING) {
                $statusConfig = [
                    'label' => 'Đang giao hàng',
                    'bg' => 'bg-orange-50',
                    'text' => 'text-orange-700',
                    'border' => 'border-orange-200',
                    'dot' => 'bg-orange-500 animate-pulse',
                    'desc' => 'Nhân viên giao hàng đang trên đường giao đơn hàng đến bạn.',
                ];
            } elseif ($delivStatus === \App\Models\Order::DELIVERY_PICKED_UP) {
                $statusConfig = [
                    'label' => 'Đã nhận hàng',
                    'bg' => 'bg-orange-50',
                    'text' => 'text-orange-700',
                    'border' => 'border-orange-200',
                    'dot' => 'bg-orange-500 animate-pulse',
                    'desc' => 'Nhân viên giao hàng đã tiếp nhận món từ nhà hàng.',
                ];
            } elseif ($orderStatus === \App\Enums\OrderStatus::PROCESSING) {
                $statusConfig = [
                    'label' => 'Đang chuẩn bị món',
                    'bg' => 'bg-orange-50',
                    'text' => 'text-orange-700',
                    'border' => 'border-orange-200',
                    'dot' => 'bg-orange-500 animate-pulse',
                    'desc' => 'Nhà hàng đã xác nhận và đầu bếp đang chế biến món ăn.',
                ];
            } else {
                $statusConfig = [
                    'label' => 'Chờ xác nhận',
                    'bg' => 'bg-amber-50',
                    'text' => 'text-amber-700',
                    'border' => 'border-amber-200',
                    'dot' => 'bg-amber-500',
                    'desc' => 'Nhà hàng đã nhận đơn và đang xác nhận với nhà bếp.',
                ];
            }
        }

        // Bước tiến trình (0 = Chờ thanh toán chưa khởi động quy trình chế biến/giao)
        if ($isDineIn) {
            $dineInStep = match ($orderStatus) {
                \App\Enums\OrderStatus::PENDING => 1,
                \App\Enums\OrderStatus::PROCESSING => 2,
                \App\Enums\OrderStatus::COMPLETED => 4,
                default => 0,
            };
        } else {
            if ($isUnpaidPrepaid || $orderStatus === \App\Enums\OrderStatus::CANCELLED) {
                $stepIndex = 0;
            } elseif ($delivStatus === \App\Models\Order::DELIVERY_FAILED) {
                $stepIndex = -1;
            } elseif ($orderStatus === \App\Enums\OrderStatus::COMPLETED || $delivStatus === \App\Models\Order::DELIVERY_DELIVERED) {
                $stepIndex = 4;
            } elseif ($delivStatus === \App\Models\Order::DELIVERY_DELIVERING) {
                $stepIndex = 3;
            } elseif ($delivStatus === \App\Models\Order::DELIVERY_PICKED_UP || $orderStatus === \App\Enums\OrderStatus::PROCESSING) {
                $stepIndex = 2;
            } else {
                $stepIndex = 1;
            }
        }

        // Điều kiện hủy đơn phía giao diện (đồng bộ kiểm soát chặt phía server)
        $canCancelOrder = $orderStatus === \App\Enums\OrderStatus::PENDING
            && !$isPaid
            && $order->payment_status !== \App\Models\Order::PAYMENT_PAID
            && !in_array($delivStatus, [
                \App\Models\Order::DELIVERY_PICKED_UP,
                \App\Models\Order::DELIVERY_DELIVERING,
                \App\Models\Order::DELIVERY_DELIVERED,
            ], true);

        $canReorder = in_array($orderStatus, [
            \App\Enums\OrderStatus::COMPLETED,
            \App\Enums\OrderStatus::CANCELLED,
        ], true);

        $paymentStatusClass = match ($order->payment_status) {
            \App\Models\Order::PAYMENT_PAID => 'text-emerald-700',
            \App\Models\Order::PAYMENT_FAILED, \App\Models\Order::PAYMENT_REFUNDED => 'text-rose-700',
            default => $isUnpaidPrepaid ? 'text-[#C25E00]' : 'text-stone-600',
        };

        $hotline = $settings['hotline'] ?? '0338990538';
    @endphp

    <div class="bg-[#FAF8F5] min-h-screen pb-16">
        <!-- Page Breadcrumb & Header (Không lặp lại mã đơn trong tiêu đề chính) -->
        <x-page-hero
            title="Chi tiết đơn hàng"
            :subtitle="$isDineIn ? 'Chi tiết thực đơn và tiến trình phục vụ tại bàn.' : 'Theo dõi trạng thái thanh toán và tiến trình giao hàng.'"
            :breadcrumbs="[
                ['name' => 'Đơn hàng của tôi', 'url' => route('site.orders')],
                ['name' => '#ORD-' . $order->id, 'url' => '']
            ]"
        />

        <div class="container mx-auto px-4 sm:px-6 lg:px-8 max-w-4xl pt-8 sm:pt-10">
            <div class="bg-white rounded-none sm:rounded-sm border border-stone-200/90 shadow-xs overflow-hidden">

                <!-- Header with Order Code & Status Badge -->
                <div class="p-6 sm:p-8 border-b border-stone-100 flex flex-wrap items-start sm:items-center justify-between gap-4">
                    <div>
                        <span class="text-xs uppercase font-bold tracking-wider text-[#C25E00]">MÃ ĐƠN HÀNG</span>
                        <h2 class="font-serif text-2xl font-bold text-stone-900">#ORD-{{ $order->id }}</h2>
                        <p class="text-xs text-stone-500 mt-1">
                            Đặt lúc: <strong class="text-stone-700">{{ $order->created_at ? $order->created_at->format('H:i - d/m/Y') : '' }}</strong>
                        </p>
                    </div>

                    <div class="text-left sm:text-right">
                        <span class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-full text-xs font-semibold border {{ $statusConfig['bg'] }} {{ $statusConfig['text'] }} {{ $statusConfig['border'] }}">
                            <span class="w-2 h-2 rounded-full {{ $statusConfig['dot'] }}"></span>
                            <span>{{ $statusConfig['label'] }}</span>
                        </span>
                        <p class="text-[11px] text-stone-500 mt-1.5 max-w-xs sm:ml-auto">{{ $statusConfig['desc'] }}</p>
                    </div>
                </div>

                <!-- Customer, Delivery/Table & Payment Details Grid -->
                <div class="p-6 sm:p-8 bg-[#FAF8F5] border-b border-stone-100 grid grid-cols-1 sm:grid-cols-3 gap-5 text-xs sm:text-sm">
                    <div>
                        <span class="block text-stone-400 text-xs font-medium mb-1">
                            {{ $isDineIn ? 'Khách hàng' : 'Người nhận' }}
                        </span>
                        <strong class="text-stone-900 block font-semibold">{{ $order->customer_name }}</strong>
                        @if(!empty($order->phone) || $order->customer_phone !== '---')
                            <span class="text-stone-600 font-mono text-xs mt-0.5 block">{{ $order->phone ?: $order->customer_phone }}</span>
                        @endif
                    </div>

                    <div>
                        @if($isDineIn)
                            <span class="block text-stone-400 text-xs font-medium mb-1">Bàn phục vụ</span>
                            <p class="text-stone-900 leading-relaxed font-semibold">
                                {{ $order->table ? ($order->table->name . ' - ' . ($order->table->floor->name ?? 'Khu vực chính')) : 'Dùng bữa tại nhà hàng' }}
                            </p>
                        @else
                            <span class="block text-stone-400 text-xs font-medium mb-1">Địa chỉ giao hàng</span>
                            <p class="text-stone-900 leading-relaxed font-medium">
                                {{ $order->address ?: 'Chưa cập nhật địa chỉ giao hàng' }}
                            </p>
                        @endif

                        @if($order->note)
                            <span class="text-[11px] text-amber-800 italic block mt-1">Ghi chú: "{{ $order->note }}"</span>
                        @endif
                    </div>

                    <div>
                        <span class="block text-stone-400 text-xs font-medium mb-1">Phương thức thanh toán</span>
                        <strong class="text-stone-900 block font-semibold">{{ $order->payment_method_name }}</strong>
                        <span class="text-xs block mt-1 font-semibold {{ $paymentStatusClass }}">
                            {{ $order->payment_status_label }}
                        </span>
                    </div>
                </div>

                @if($isUnpaidPrepaid)
                    <!-- Callout Tiếp tục thanh toán cho đơn VietQR chưa thanh toán -->
                    <div class="px-6 sm:px-8 pt-6">
                        <div class="p-4 sm:p-5 rounded-md bg-[#FFF8F1] border border-[#F5D0A9]">
                            <div class="flex items-start gap-2.5 text-[#B45309] mb-1.5">
                                <i class="fa-solid fa-circle-exclamation mt-0.5 text-sm"></i>
                                <strong class="text-sm font-bold">Đơn hàng đang chờ thanh toán</strong>
                            </div>
                            <p class="text-xs sm:text-sm text-stone-700 mb-4 leading-relaxed">
                                Quý khách vui lòng hoàn tất thanh toán để nhà hàng xác nhận và chuẩn bị món ăn.
                            </p>
                            <a href="{{ route('site.vietqr.pay', $order->id) }}"
                               class="w-full inline-flex items-center justify-center gap-2 px-5 py-3 rounded-sm bg-[#C25E00] hover:bg-[#A34E00] text-white text-xs sm:text-sm font-bold uppercase tracking-wider transition-colors shadow-xs">
                                <i class="fa-solid fa-qrcode"></i>
                                <span>TIẾP TỤC THANH TOÁN</span>
                            </a>
                        </div>
                    </div>
                @endif

                @if($orderStatus !== \App\Enums\OrderStatus::CANCELLED)
                    @if($isDineIn)
                        <!-- Tiến trình phục vụ tại bàn (Dine-in) -->
                        <div class="p-6 sm:p-8 bg-white border-b border-stone-100">
                            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-6">
                                <div>
                                    <span class="text-xs uppercase font-bold tracking-wider text-[#C25E00]">PHỤC VỤ TẠI BÀN</span>
                                    <h3 class="font-serif text-lg font-bold text-stone-900 mt-0.5">Tiến trình đơn hàng</h3>
                                </div>
                                <div class="flex items-center gap-2">
                                    @if($order->table_id && (int)session('table_id') === (int)$order->table_id && in_array($orderStatus, [\App\Enums\OrderStatus::PENDING, \App\Enums\OrderStatus::PROCESSING], true))
                                        <a href="{{ route('site.table.scan', $order->table_id) }}"
                                           class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded bg-amber-50 hover:bg-amber-100 text-[#C25E00] border border-amber-200 text-xs font-semibold transition-colors">
                                            <i class="fa-solid fa-utensils"></i>
                                            <span>Gọi thêm món tại bàn</span>
                                        </a>
                                    @endif
                                    <a href="tel:{{ $hotline }}"
                                       class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded bg-stone-100 hover:bg-stone-200 text-stone-700 text-xs font-semibold transition-colors">
                                        <i class="fa-solid fa-bell-concierge text-[#C25E00]"></i>
                                        <span>Gọi nhân viên phục vụ</span>
                                    </a>
                                </div>
                            </div>

                            <div class="relative">
                                <div class="hidden sm:block absolute top-4 left-0 right-0 h-0.5 bg-stone-200 z-0"></div>
                                <div class="grid grid-cols-1 sm:grid-cols-4 gap-4 relative z-10">
                                    <div class="flex sm:flex-col items-center gap-3 sm:gap-2 text-left sm:text-center">
                                        <div class="w-8 h-8 rounded-full flex items-center justify-center text-xs font-bold {{ $dineInStep >= 1 ? 'bg-[#C25E00] text-white shadow-xs' : 'bg-stone-100 text-stone-400 border border-stone-300' }}">1</div>
                                        <div>
                                            <span class="text-xs font-bold block {{ $dineInStep >= 1 ? 'text-stone-800' : 'text-stone-400' }}">Tiếp nhận yêu cầu</span>
                                            <span class="text-[11px] text-stone-400">Nhân viên xác nhận bàn</span>
                                        </div>
                                    </div>
                                    <div class="flex sm:flex-col items-center gap-3 sm:gap-2 text-left sm:text-center">
                                        <div class="w-8 h-8 rounded-full flex items-center justify-center text-xs font-bold {{ $dineInStep >= 2 ? 'bg-[#C25E00] text-white shadow-xs' : 'bg-stone-100 text-stone-400 border border-stone-300' }}">2</div>
                                        <div>
                                            <span class="text-xs font-bold block {{ $dineInStep >= 2 ? 'text-stone-800' : 'text-stone-400' }}">Đang chế biến</span>
                                            <span class="text-[11px] text-stone-400">Bếp chuẩn bị món ăn</span>
                                        </div>
                                    </div>
                                    <div class="flex sm:flex-col items-center gap-3 sm:gap-2 text-left sm:text-center">
                                        <div class="w-8 h-8 rounded-full flex items-center justify-center text-xs font-bold {{ $dineInStep >= 2 ? 'bg-[#C25E00] text-white shadow-xs' : 'bg-stone-100 text-stone-400 border border-stone-300' }}">3</div>
                                        <div>
                                            <span class="text-xs font-bold block {{ $dineInStep >= 2 ? 'text-stone-800' : 'text-stone-400' }}">Phục vụ tại bàn</span>
                                            <span class="text-[11px] text-stone-400">Lên món nóng hổi</span>
                                        </div>
                                    </div>
                                    <div class="flex sm:flex-col items-center gap-3 sm:gap-2 text-left sm:text-center">
                                        <div class="w-8 h-8 rounded-full flex items-center justify-center text-xs font-bold {{ $dineInStep >= 4 ? 'bg-emerald-600 text-white shadow-xs' : 'bg-stone-100 text-stone-400 border border-stone-300' }}">4</div>
                                        <div>
                                            <span class="text-xs font-bold block {{ $dineInStep >= 4 ? 'text-stone-800' : 'text-stone-400' }}">Hoàn tất</span>
                                            <span class="text-[11px] text-stone-400">Đã thanh toán hóa đơn</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    @else
                        <!-- Tiến trình đơn hàng giao tận nơi (Delivery) -->
                        <div class="p-6 sm:p-8 bg-white border-b border-stone-100">
                            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-6">
                                <div>
                                    <h3 class="font-serif text-lg font-bold text-stone-900">Tiến trình đơn hàng</h3>
                                    @if(!$isUnpaidPrepaid)
                                        <p class="text-xs text-stone-500 mt-0.5">
                                            Trạng thái hiện tại: <strong class="text-stone-800">{{ $order->customer_delivery_status_label }}</strong>
                                        </p>
                                    @endif
                                </div>
                                <div class="flex items-center gap-2">
                                    <a href="tel:{{ $hotline }}"
                                       class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded bg-stone-100 hover:bg-stone-200 text-stone-700 text-xs font-semibold transition-colors">
                                        <i class="fa-solid fa-phone text-[#C25E00]"></i>
                                        <span>Liên hệ nhà hàng</span>
                                    </a>
                                </div>
                            </div>

                            @if($delivStatus === \App\Models\Order::DELIVERY_FAILED && !$isUnpaidPrepaid)
                                <div class="p-4 rounded-lg bg-rose-50 border border-rose-200 text-rose-800 text-xs mb-6">
                                    <strong class="font-bold block mb-1">Giao hàng chưa thành công</strong>
                                    <span>{{ $order->delivery_note ?: 'Nhân viên giao hàng không liên lạc được với người nhận hoặc khách hẹn giao lại sau.' }}</span>
                                </div>
                            @else
                                <!-- Timeline 4 bước đồng bộ tiến trình & thanh toán -->
                                <div class="relative mb-6">
                                    <div class="hidden sm:block absolute top-4 left-0 right-0 h-0.5 bg-stone-200 z-0"></div>
                                    <div class="grid grid-cols-1 sm:grid-cols-4 gap-4 relative z-10">
                                        <!-- Bước 1: Chờ xác nhận -->
                                        <div class="flex sm:flex-col items-center gap-3 sm:gap-2 text-left sm:text-center">
                                            <div class="w-8 h-8 rounded-full flex items-center justify-center text-xs font-bold {{ $stepIndex >= 1 ? 'bg-[#C25E00] text-white shadow-xs' : 'bg-stone-100 text-stone-400 border border-stone-300' }}">
                                                1
                                            </div>
                                            <div>
                                                <span class="text-xs font-bold block {{ $stepIndex >= 1 ? 'text-stone-800' : 'text-stone-400' }}">Chờ xác nhận</span>
                                                <span class="text-[11px] text-stone-400">
                                                    {{ $isUnpaidPrepaid ? 'Chờ hoàn tất thanh toán' : 'Tiếp nhận đơn hàng' }}
                                                </span>
                                            </div>
                                        </div>

                                        <!-- Bước 2: Chuẩn bị món & Nhân viên giao hàng nhận món -->
                                        <div class="flex sm:flex-col items-center gap-3 sm:gap-2 text-left sm:text-center">
                                            <div class="w-8 h-8 rounded-full flex items-center justify-center text-xs font-bold {{ $stepIndex >= 2 ? 'bg-[#C25E00] text-white shadow-xs' : 'bg-stone-100 text-stone-400 border border-stone-300' }}">
                                                2
                                            </div>
                                            <div>
                                                <span class="text-xs font-bold block {{ $stepIndex >= 2 ? 'text-stone-800' : 'text-stone-400' }}">
                                                    {{ $delivStatus === \App\Models\Order::DELIVERY_PICKED_UP ? 'Đã nhận hàng' : 'Chuẩn bị món' }}
                                                </span>
                                                <span class="text-[11px] text-stone-400">
                                                    {{ $delivStatus === \App\Models\Order::DELIVERY_PICKED_UP ? 'Nhân viên giao hàng đã nhận món' : 'Đầu bếp đang chế biến' }}
                                                </span>
                                            </div>
                                        </div>

                                        <!-- Bước 3: Đang giao hàng -->
                                        <div class="flex sm:flex-col items-center gap-3 sm:gap-2 text-left sm:text-center">
                                            <div class="w-8 h-8 rounded-full flex items-center justify-center text-xs font-bold {{ $stepIndex >= 3 ? 'bg-[#C25E00] text-white shadow-xs' : 'bg-stone-100 text-stone-400 border border-stone-300' }}">
                                                3
                                            </div>
                                            <div>
                                                <span class="text-xs font-bold block {{ $stepIndex >= 3 ? 'text-stone-800' : 'text-stone-400' }}">Đang giao hàng</span>
                                                <span class="text-[11px] text-stone-400">Trên đường giao đến bạn</span>
                                            </div>
                                        </div>

                                        <!-- Bước 4: Hoàn tất -->
                                        <div class="flex sm:flex-col items-center gap-3 sm:gap-2 text-left sm:text-center">
                                            <div class="w-8 h-8 rounded-full flex items-center justify-center text-xs font-bold {{ $stepIndex >= 4 ? 'bg-emerald-600 text-white shadow-xs' : 'bg-stone-100 text-stone-400 border border-stone-300' }}">
                                                4
                                            </div>
                                            <div>
                                                <span class="text-xs font-bold block {{ $stepIndex >= 4 ? 'text-stone-800' : 'text-stone-400' }}">Hoàn tất</span>
                                                <span class="text-[11px] text-stone-400">Giao hàng thành công</span>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            @endif

                            <!-- Thông tin Nhân viên giao hàng nếu đã phân công -->
                            @if($order->shipper_name && !$isUnpaidPrepaid)
                                @php
                                    $canContactDeliveryStaff = in_array($delivStatus, [\App\Models\Order::DELIVERY_PICKED_UP, \App\Models\Order::DELIVERY_DELIVERING], true)
                                        && $orderStatus !== \App\Enums\OrderStatus::CANCELLED
                                        && $orderStatus !== \App\Enums\OrderStatus::COMPLETED
                                        && !empty($order->shipper_phone);
                                @endphp
                                <div class="p-4 rounded-lg bg-stone-50 border border-stone-200/90 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 text-xs">
                                    <div class="flex items-center gap-3">
                                        <div class="w-10 h-10 rounded-full bg-amber-100 text-[#C25E00] flex items-center justify-center font-bold text-sm shrink-0">
                                            <i class="fa-solid fa-person-biking"></i>
                                        </div>
                                        <div>
                                            <span class="text-[10px] uppercase font-bold tracking-wider text-stone-400 block">Nhân viên giao hàng</span>
                                            <strong class="text-stone-900 font-bold text-sm">{{ $order->shipper_name }}</strong>
                                            @if($canContactDeliveryStaff)
                                                <span class="text-stone-500 font-mono text-xs block">{{ $order->shipper_phone }}</span>
                                            @endif
                                        </div>
                                    </div>

                                    @if($canContactDeliveryStaff)
                                        <div class="flex items-center gap-2 pt-2 sm:pt-0">
                                            <a href="tel:{{ $order->shipper_phone }}" class="flex-1 sm:flex-none inline-flex items-center justify-center gap-1.5 px-3 py-2 rounded bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold transition-colors shadow-xs">
                                                <i class="fa-solid fa-phone"></i>
                                                <span>Gọi nhân viên giao</span>
                                            </a>
                                            <a href="https://zalo.me/{{ preg_replace('/[^0-9]/', '', $order->shipper_phone) }}" target="_blank" rel="noopener noreferrer" class="flex-1 sm:flex-none inline-flex items-center justify-center gap-1.5 px-3 py-2 rounded bg-[#0068FF] hover:bg-[#0054d1] text-white text-xs font-semibold transition-colors shadow-xs">
                                                <span>Nhắn Zalo</span>
                                            </a>
                                        </div>
                                    @elseif($delivStatus === \App\Models\Order::DELIVERY_DELIVERED || $orderStatus === \App\Enums\OrderStatus::COMPLETED)
                                        <div class="text-emerald-700 font-semibold text-xs">
                                            Đơn hàng đã hoàn tất giao hàng
                                        </div>
                                    @elseif($delivStatus === \App\Models\Order::DELIVERY_FAILED)
                                        <div class="text-rose-600 font-semibold text-xs">
                                            Giao hàng không thành công (Đang xử lý tại nhà hàng)
                                        </div>
                                    @endif
                                </div>
                            @endif
                        </div>
                    @endif
                @endif

                <!-- Danh sách món ăn & Chi tiết thanh toán -->
                <div class="p-6 sm:p-8">
                    <h3 class="font-serif text-lg font-bold text-stone-900 mb-4">Danh sách món ăn</h3>
                    <div class="divide-y divide-stone-100">
                        @foreach ($orderDetails as $detail)
                            <div class="py-3.5 first:pt-0 flex items-center justify-between gap-4 {{ $detail->status === 'cancelled' ? 'opacity-50 line-through' : '' }}">
                                <div class="flex items-center gap-3.5 min-w-0">
                                    <div class="w-12 h-12 rounded-none sm:rounded-sm bg-stone-100 border border-stone-200/80 overflow-hidden shrink-0">
                                        <img src="{{ $detail->product?->image_url ?? asset('images/default-product.png') }}"
                                             alt="{{ $detail->product?->name ?? 'Món ăn' }}"
                                             class="w-full h-full object-cover">
                                    </div>
                                    <div class="min-w-0">
                                        <h4 class="font-bold text-stone-900 text-xs sm:text-sm truncate">
                                            {{ $detail->product?->name ?? 'Món ăn' }}
                                        </h4>
                                        <div class="text-[11px] sm:text-xs text-stone-500 mt-0.5 flex flex-wrap items-center gap-x-2">
                                            <span>Số lượng: <strong class="text-stone-700">{{ $detail->qty }}</strong></span>
                                            <span class="text-stone-300">•</span>
                                            <span>Đơn giá: {{ number_format($detail->price, 0, ',', '.') }}₫</span>
                                        </div>
                                    </div>
                                </div>

                                <div class="text-right font-bold text-stone-900 text-xs sm:text-sm shrink-0">
                                    {{ number_format($detail->amount, 0, ',', '.') }}₫
                                </div>
                            </div>
                        @endforeach
                    </div>

                    <!-- Bảng tóm tắt chi phí -->
                    <div class="mt-4 pt-4 border-t border-stone-200 space-y-2.5 text-xs sm:text-sm">
                        <div class="flex items-center justify-between text-stone-600">
                            <span>Tạm tính món ăn</span>
                            <span class="font-semibold text-stone-900">{{ number_format($itemsSubtotal, 0, ',', '.') }}₫</span>
                        </div>

                        @if($isDineIn)
                            @if($discountAmount > 0)
                                <div class="flex items-center justify-between text-stone-600">
                                    <span>Ưu đãi dùng bữa tại bàn (-10%)</span>
                                    <span class="font-semibold text-emerald-700">-{{ number_format($discountAmount, 0, ',', '.') }}₫</span>
                                </div>
                            @endif
                        @else
                            <div class="flex items-center justify-between text-stone-600">
                                <span>Phí giao hàng</span>
                                @if($shippingFee > 0)
                                    <span class="font-semibold text-stone-900">{{ number_format($shippingFee, 0, ',', '.') }}₫</span>
                                @else
                                    <span class="font-semibold text-emerald-700">Miễn phí</span>
                                @endif
                            </div>
                        @endif

                        <div class="pt-3 border-t border-stone-200 flex items-center justify-between">
                            <span class="font-bold text-stone-900 text-sm sm:text-base">Tổng thanh toán</span>
                            <span class="font-serif font-bold text-xl sm:text-2xl text-[#C25E00]">
                                {{ number_format($finalTotal, 0, ',', '.') }}₫
                            </span>
                        </div>
                    </div>
                </div>

                <!-- Footer Actions -->
                <div class="p-6 sm:p-8 bg-[#FAF8F5] border-t border-stone-100 flex flex-wrap items-center justify-between gap-4">
                    <a href="{{ route('site.orders') }}"
                       class="text-xs font-semibold text-stone-600 hover:text-stone-900 flex items-center gap-1.5 transition-colors">
                        <i class="fa-solid fa-arrow-left text-[10px]"></i>
                        <span>Quay lại danh sách đơn hàng</span>
                    </a>

                    <div class="flex items-center gap-3">
                        @if ($canCancelOrder)
                            <button type="button"
                                    onclick="toggleCancelModal()"
                                    class="px-4 py-2 rounded-none sm:rounded-sm bg-white hover:bg-rose-50 text-rose-700 font-semibold text-xs border border-rose-200 transition-colors cursor-pointer">
                                Hủy đơn hàng
                            </button>
                        @endif

                        @if ($canReorder)
                            <form action="{{ route('site.orders.reorder', $order->id) }}" method="POST" class="inline">
                                @csrf
                                <button type="submit"
                                        class="px-5 py-2.5 rounded-none sm:rounded-sm bg-[#C25E00] hover:bg-[#A34E00] text-white font-semibold text-xs shadow-xs transition-colors cursor-pointer inline-flex items-center">
                                    <i class="fa-solid fa-rotate-right mr-1.5"></i>
                                    <span>Đặt lại món</span>
                                </button>
                            </form>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>

    @if ($canCancelOrder)
        <!-- Modal Cancel Order -->
        <div id="cancelModal" class="fixed inset-0 bg-stone-950/60 backdrop-blur-xs hidden flex items-center justify-center z-[999999] p-4" style="z-index: 999999 !important;">
            <div class="bg-white rounded-none sm:rounded-sm max-w-md w-full p-6 sm:p-8 shadow-xl border border-stone-200">
                <h3 class="font-serif text-xl font-bold text-stone-900 mb-2">Hủy đơn hàng #ORD-{{ $order->id }}</h3>
                <p class="text-xs text-stone-600 mb-5 leading-relaxed">
                    Vui lòng chọn lý do để nhà hàng hoàn thiện chất lượng dịch vụ:
                </p>

                <form action="{{ route('site.orders.cancel', $order->id) }}" method="POST" class="space-y-4">
                    @csrf
                    <div class="space-y-2.5 text-xs text-stone-700">
                        <label class="flex items-center gap-2 p-2.5 rounded-none sm:rounded-sm border border-stone-200 hover:bg-stone-50 cursor-pointer">
                            <input type="checkbox" name="reasons[]" value="Tôi bận việc đột xuất" class="accent-[#C25E00]">
                            <span>Tôi bận việc đột xuất</span>
                        </label>
                        <label class="flex items-center gap-2 p-2.5 rounded-none sm:rounded-sm border border-stone-200 hover:bg-stone-50 cursor-pointer">
                            <input type="checkbox" name="reasons[]" value="Đặt nhầm món ăn hoặc số lượng" class="accent-[#C25E00]">
                            <span>Đặt nhầm món ăn hoặc số lượng</span>
                        </label>
                        <label class="flex items-center gap-2 p-2.5 rounded-none sm:rounded-sm border border-stone-200 hover:bg-stone-50 cursor-pointer">
                            <input type="checkbox" name="reasons[]" value="Thời gian chờ đợi lâu hơn dự kiến" class="accent-[#C25E00]">
                            <span>Thời gian chờ đợi lâu hơn dự kiến</span>
                        </label>
                        <label class="flex items-center gap-2 p-2.5 rounded-none sm:rounded-sm border border-stone-200 hover:bg-stone-50 cursor-pointer">
                            <input type="checkbox" id="otherReasonCheckbox" name="reasons[]" value="Lý do khác" class="accent-[#C25E00]" onchange="toggleOtherReasonInput()">
                            <span>Lý do khác</span>
                        </label>
                        <input type="text"
                               id="otherReasonInput"
                               name="other_reason"
                               class="w-full p-2.5 text-xs border border-stone-300 rounded-none sm:rounded-sm hidden focus:outline-none focus:border-[#C25E00]"
                               placeholder="Nhập lý do khác...">
                    </div>

                    <div class="flex items-center justify-end gap-3 pt-4 border-t border-stone-100">
                        <button type="button"
                                onclick="toggleCancelModal()"
                                class="px-4 py-2 rounded-none sm:rounded-sm bg-stone-100 hover:bg-stone-200 text-stone-700 text-xs font-semibold transition-colors cursor-pointer">
                            Giữ lại đơn
                        </button>
                        <button type="submit"
                                class="px-4 py-2 rounded-none sm:rounded-sm bg-rose-600 hover:bg-rose-700 text-white text-xs font-semibold shadow-xs transition-colors cursor-pointer">
                            Xác nhận hủy
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    <script>
        function toggleCancelModal() {
            const modal = document.getElementById('cancelModal');
            if (modal) modal.classList.toggle('hidden');
        }

        function toggleOtherReasonInput() {
            const cb = document.getElementById('otherReasonCheckbox');
            const inp = document.getElementById('otherReasonInput');
            if (cb && inp) {
                if (cb.checked) inp.classList.remove('hidden');
                else inp.classList.add('hidden');
            }
        }

        @if(!in_array($orderStatus, [\App\Enums\OrderStatus::COMPLETED, \App\Enums\OrderStatus::CANCELLED], true))
        (function () {
            const checkUrl = '{{ route("api.payment.check-status", $order->id) }}';
            const initialState = {
                status: {{ $orderStatus }},
                paymentStatus: '{{ (string) ($order->payment_status ?? \App\Models\Order::PAYMENT_PENDING) }}',
                deliveryStatus: '{{ (string) ($order->delivery_status ?? '') }}'
            };

            setInterval(function () {
                if (document.hidden) return;
                fetch(checkUrl + '?_t=' + Date.now(), {
                    headers: { 'Accept': 'application/json' },
                    cache: 'no-store'
                })
                    .then(function (res) { return res.ok ? res.json() : null; })
                    .then(function (data) {
                        if (!data || !data.success) return;
                        const nextStatus = Number(data.status);
                        const nextPay = String(data.payment_status ?? '');
                        const nextDeliv = String(data.delivery_status ?? '');
                        if (
                            nextStatus !== initialState.status ||
                            nextPay !== initialState.paymentStatus ||
                            nextDeliv !== initialState.deliveryStatus
                        ) {
                            window.location.reload();
                        }
                    })
                    .catch(function () {});
            }, 5000);
        })();
        @endif
    </script>
</x-layout-frontend>
