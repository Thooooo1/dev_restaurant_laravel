<x-layout-frontend>
    @php
        $isDineIn = $order->isDineIn();
        $isPaidInitial = $isPaid ?? ($order->isPaid() || $order->payment_status === \App\Models\Order::PAYMENT_PAID);
        $remainingInitial = isset($remainingSeconds) ? max(0, (int) $remainingSeconds) : 180;
        $isExpiredInitial = !$isPaidInitial && ($isExpired ?? ($remainingInitial <= 0));
        $initialMins = str_pad((string) floor($remainingInitial / 60), 2, '0', STR_PAD_LEFT);
        $initialSecs = str_pad((string) ($remainingInitial % 60), 2, '0', STR_PAD_LEFT);
        $paidAtFormatted = $order->paid_at
            ? $order->paid_at->format('H:i - d/m/Y')
            : ($isPaidInitial ? now()->format('H:i - d/m/Y') : now()->format('H:i - d/m/Y'));

        $orderStatusInt = (int) $order->status;
        if ($isDineIn) {
            $orderStatusLabelInitial = match ($orderStatusInt) {
                \App\Enums\OrderStatus::PENDING => 'Chờ xác nhận',
                \App\Enums\OrderStatus::PROCESSING => $isPaidInitial ? 'Đã thanh toán' : 'Đang phục vụ tại bàn',
                default => 'Hoàn tất dùng bữa',
            };
            $orderGuideCopy = 'Nhà hàng đã ghi nhận thanh toán cho bàn phục vụ của quý khách.';
        } elseif ($order->isTakeaway() || $order->isPos()) {
            $orderStatusLabelInitial = $orderStatusInt === \App\Enums\OrderStatus::COMPLETED
                ? 'Đã hoàn tất'
                : 'Nhà hàng đang chuẩn bị món';
            $orderGuideCopy = 'Nhà hàng sẽ chuẩn bị và bàn giao món ăn cho quý khách.';
        } else {
            $orderStatusLabelInitial = match ($order->delivery_status) {
                \App\Models\Order::DELIVERY_PICKED_UP => 'Đã nhận hàng',
                \App\Models\Order::DELIVERY_DELIVERING => 'Đang giao hàng',
                \App\Models\Order::DELIVERY_DELIVERED => 'Giao hàng thành công',
                default => $orderStatusInt === \App\Enums\OrderStatus::COMPLETED
                    ? 'Giao hàng thành công'
                    : ($orderStatusInt === \App\Enums\OrderStatus::PROCESSING
                        ? 'Chờ nhà hàng xác nhận & chuẩn bị món'
                        : 'Chờ nhà hàng xác nhận'),
            };
            $orderGuideCopy = 'Nhà hàng sẽ tiếp nhận và chuẩn bị món ăn sau khi xác nhận đơn hàng.';
        }

        $trackUrl = (auth()->check() && (int)$order->user_id === (int)auth()->id())
            ? route('site.orders.detail', $order->id)
            : ($order->table_id ? route('site.table.bill', $order->table_id) : route('site.orders'));

        $canUseDemoPaymentSimulator = config('payment.mode', 'production') === 'demo' && !app()->environment('production');
        $hotline = $settings['hotline'] ?? '0338990538';
    @endphp

    <div class="bg-[#FAF8F5] min-h-screen py-8 sm:py-10">
        <div class="container mx-auto px-4 sm:px-6 max-w-5xl">
            <!-- Header -->
            <div class="text-center mb-6 sm:mb-8">
                <span class="block text-[11px] font-bold uppercase tracking-[0.2em] text-[#C25E00] mb-1">
                    CIVILIZE RESTAURANT
                </span>
                <h1 class="font-serif text-2xl sm:text-3xl font-bold text-stone-900 tracking-tight">
                    Thanh toán đơn hàng
                </h1>
                <p id="pageHeaderSubtitle" class="text-xs sm:text-sm text-stone-600 mt-1 max-w-lg mx-auto">
                    {{ $isPaidInitial ? 'Giao dịch của quý khách đã được hệ thống xác nhận thành công.' : 'Hoàn tất thanh toán để nhà hàng tiếp nhận và chuẩn bị đơn hàng của quý khách.' }}
                </p>
            </div>

            @if(!$isPaidInitial)
                <!-- STATE 1: CHỜ THANH TOÁN (2 cột cân đối, chỉ tồn tại khi đơn chưa thanh toán) -->
                <div id="qrPendingState" class="{{ $isExpiredInitial ? 'hidden' : '' }} grid grid-cols-1 lg:grid-cols-12 gap-5 lg:gap-6 items-stretch">
                    <!-- Left Column: QR Code & Live Polling Status -->
                    <div class="lg:col-span-6 bg-white rounded-sm border border-stone-200/90 p-5 sm:p-7 flex flex-col justify-between text-center">
                        <div class="w-full">
                            <h2 class="font-serif text-lg sm:text-xl font-bold text-stone-900">
                                Quét mã thanh toán
                            </h2>
                            <p class="text-xs text-stone-500 mt-1 mb-4">
                                Sử dụng ứng dụng ngân hàng hoặc ví điện tử hỗ trợ VietQR
                            </p>

                            <div class="flex justify-center">
                                <img src="{{ $qrUrl }}"
                                     alt="Mã VietQR thanh toán đơn #ORD-{{ $order->id }}"
                                     id="vietqrImage"
                                     class="w-[260px] h-[260px] max-w-full object-contain mx-auto border border-stone-100 rounded-sm p-2 bg-white">
                            </div>
                        </div>

                        <div class="w-full mt-5">
                            <div class="flex items-center justify-center gap-1.5 text-xs text-stone-700 font-medium">
                                <i class="fa-regular fa-clock text-[#C25E00]"></i>
                                <span>Thời gian còn lại:</span>
                                <span id="vietqrCountdown" class="font-mono font-bold text-[#C25E00]">{{ $initialMins }}:{{ $initialSecs }}</span>
                            </div>

                            <div class="w-full border-t border-stone-100 my-3.5"></div>

                            <div id="paymentStatusIndicator" class="flex items-center justify-center gap-2 text-xs sm:text-sm font-medium text-[#C25E00]">
                                <span id="paymentStatusDot" class="inline-block w-2 h-2 rounded-full bg-[#C25E00]"></span>
                                <span id="paymentStatusText">Đang chờ thanh toán</span>
                            </div>

                            <div class="mt-3.5 flex flex-col gap-2">
                                <button type="button"
                                        id="btnCheckTransactionNow"
                                        onclick="window.checkTransactionNow(false)"
                                        class="w-full py-2 px-4 bg-white hover:bg-stone-50 text-stone-700 border border-stone-300 font-semibold rounded-sm transition-colors cursor-pointer text-xs inline-flex items-center justify-center gap-1.5">
                                    <i class="fa-solid fa-rotate text-[11px] text-[#C25E00]"></i>
                                    <span>Kiểm tra trạng thái giao dịch</span>
                                </button>

                                @if ($canUseDemoPaymentSimulator)
                                    <button type="button"
                                            id="btnSimulatePayment"
                                            onclick="triggerSimulatePayment()"
                                            class="w-full py-2.5 px-4 bg-stone-100 hover:bg-stone-200 text-stone-800 border border-stone-200 font-semibold rounded-sm transition-colors cursor-pointer text-xs">
                                        Xác nhận đã thanh toán (Chế độ Test)
                                    </button>
                                @endif
                            </div>

                            <p id="pendingStatusFeedback" class="hidden mt-2.5 text-[11px] text-stone-600 leading-relaxed"></p>
                        </div>
                    </div>

                    <!-- Right Column: Order & Bank Transfer Info -->
                    <div class="lg:col-span-6 bg-white rounded-sm border border-stone-200/90 p-5 sm:p-7 flex flex-col justify-between">
                        <div>
                            <div class="flex items-center justify-between pb-3.5 border-b border-stone-100">
                                <h2 class="font-serif text-base sm:text-lg font-bold text-stone-900">
                                    Thông tin đơn hàng
                                </h2>
                                <span class="text-xs sm:text-sm font-mono font-semibold text-stone-500">#ORD-{{ $order->id }}</span>
                            </div>

                            <div class="py-4 border-b border-stone-100">
                                <span class="block text-xs text-stone-500 mb-1">Số tiền cần thanh toán</span>
                                <span class="text-3xl sm:text-4xl font-extrabold text-[#C25E00] tracking-tight tabular-nums">
                                    {{ number_format($order->total_price, 0, ',', '.') }}₫
                                </span>
                            </div>

                            <div class="pt-4 space-y-3.5">
                                <div>
                                    <span class="block text-xs text-stone-500 mb-0.5">Ngân hàng thụ hưởng</span>
                                    <span class="text-sm font-bold text-stone-900">{{ $bankInfo['bank_name'] }}</span>
                                </div>

                                <div>
                                    <span class="block text-xs text-stone-500 mb-0.5">Chủ tài khoản</span>
                                    <span class="text-sm font-bold text-stone-900 uppercase">{{ $bankInfo['account_name'] }}</span>
                                </div>

                                <div>
                                    <span class="block text-xs text-stone-500 mb-0.5">Số tài khoản</span>
                                    <div class="flex items-center justify-between gap-3">
                                        <span class="font-mono font-bold text-stone-900 text-sm sm:text-base tracking-wide">{{ $bankInfo['account_no'] }}</span>
                                        <button type="button"
                                                onclick="copyText('{{ $bankInfo['account_no'] }}', 'Đã sao chép số tài khoản!')"
                                                class="px-3 py-1 bg-stone-50 hover:bg-stone-100 border border-stone-200 rounded-sm text-xs font-semibold text-stone-700 transition-colors cursor-pointer whitespace-nowrap shrink-0 inline-flex items-center gap-1">
                                            <i class="fa-regular fa-copy text-stone-500 text-[11px]"></i>
                                            <span>Sao chép</span>
                                        </button>
                                    </div>
                                </div>

                                <div class="p-3.5 bg-[#FAF8F5] border border-stone-200/90 rounded-sm flex items-center justify-between gap-4">
                                    <div class="min-w-0">
                                        <span class="block text-xs text-stone-500 mb-0.5">Nội dung chuyển khoản</span>
                                        <span class="text-base sm:text-lg font-bold text-stone-900 font-mono tracking-wide" id="memoText">{{ $memo }}</span>
                                    </div>
                                    <button type="button"
                                            onclick="copyText('{{ $memo }}', 'Đã sao chép nội dung chuyển khoản!')"
                                            class="px-3 py-1.5 bg-white hover:bg-stone-50 border border-stone-300 rounded-sm text-xs font-semibold text-stone-800 transition-colors cursor-pointer whitespace-nowrap shrink-0 inline-flex items-center gap-1.5">
                                        <i class="fa-regular fa-copy text-stone-500"></i>
                                        <span>Sao chép</span>
                                    </button>
                                </div>
                            </div>
                        </div>

                        <div class="mt-4 pt-3.5 border-t border-stone-100 text-[11px] sm:text-xs text-stone-600 leading-relaxed">
                            Vui lòng chuyển khoản đúng số tiền và nội dung để giao dịch được đối chiếu tự động. Nếu đã chuyển khoản sai số tiền hoặc sai nội dung, vui lòng không chuyển lại nhiều lần và liên hệ hỗ trợ qua Hotline
                            <strong class="text-stone-800">{{ $hotline }}</strong>.
                        </div>
                    </div>
                </div>

                <!-- STATE 2: HẾT HẠN THANH TOÁN -->
                <div id="qrExpiredState" class="{{ $isExpiredInitial ? '' : 'hidden' }} max-w-xl mx-auto bg-white rounded-sm border border-stone-200/90 p-6 sm:p-8 text-center">
                    <div class="w-12 h-12 rounded-full bg-amber-50 border border-amber-200 text-[#C25E00] flex items-center justify-center text-lg mx-auto mb-4">
                        <i class="fa-regular fa-clock"></i>
                    </div>
                    <h2 class="font-serif text-xl sm:text-2xl font-bold text-stone-900">
                        Phiên thanh toán QR đã hết hạn
                    </h2>
                    <p class="text-xs sm:text-sm text-stone-600 mt-2 leading-relaxed">
                        Thời gian hiệu lực của mã VietQR cho đơn hàng <strong>#ORD-{{ $order->id }}</strong> đã kết thúc.
                        Hệ thống sẽ kiểm tra trạng thái giao dịch trước khi cấp lại phiên thanh toán nhằm tránh phát sinh thanh toán trùng lặp.
                    </p>
                    <p class="text-xs text-stone-600 mt-3 p-3 bg-[#FAF8F5] border border-stone-200/80 rounded-sm leading-relaxed">
                        Nếu quý khách đã chuyển khoản nhưng hệ thống chưa ghi nhận, vui lòng chọn <strong>Kiểm tra giao dịch</strong> hoặc liên hệ hỗ trợ Hotline <strong>{{ $hotline }}</strong> trước khi thực hiện lại.
                    </p>

                    <p id="expiredCheckFeedback" class="hidden mt-3 text-xs font-medium text-amber-800"></p>

                    <div class="mt-6 grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <button type="button"
                                onclick="window.checkTransactionNow(true)"
                                class="py-2.5 px-4 bg-white hover:bg-stone-50 text-stone-800 border border-stone-300 text-xs font-bold uppercase tracking-wider rounded-sm transition-colors cursor-pointer inline-flex items-center justify-center gap-1.5">
                            <i class="fa-solid fa-rotate text-[#C25E00]"></i>
                            <span>Kiểm tra giao dịch</span>
                        </button>
                        <button type="button"
                                id="btnRenewVietQr"
                                onclick="window.regenerateVietQrSession()"
                                class="py-2.5 px-4 bg-[#C25E00] hover:bg-[#A34E00] text-white text-xs font-bold uppercase tracking-wider rounded-sm transition-colors cursor-pointer">
                            Tiếp tục thanh toán lại
                        </button>
                    </div>
                </div>
            @endif

            <!-- STATE 3: THANH TOÁN THÀNH CÔNG (Thay thế hoàn toàn khu vực QR & đếm ngược) -->
            <div id="qrSuccessState" class="{{ $isPaidInitial ? '' : 'hidden' }} max-w-3xl mx-auto">
                <div class="text-center mb-6">
                    <div class="w-14 h-14 rounded-full bg-emerald-50 border border-emerald-200 text-emerald-700 flex items-center justify-center text-2xl mx-auto mb-3.5">
                        <i class="fa-solid fa-check"></i>
                    </div>
                    <h2 class="font-serif text-2xl sm:text-3xl font-bold text-stone-900">
                        Thanh toán thành công!
                    </h2>
                    <p class="text-xs sm:text-sm text-stone-600 mt-1.5 leading-relaxed">
                        Cảm ơn quý khách đã lựa chọn nhà hàng. Giao dịch của quý khách đã được xác nhận.
                    </p>
                </div>

                <!-- 2 Khối thông tin cân đối -->
                <div class="grid grid-cols-1 md:grid-cols-2 gap-5 items-stretch">
                    <!-- Khối bên trái: Thông tin giao dịch -->
                    <div class="bg-white rounded-sm border border-stone-200/90 p-5 sm:p-6 flex flex-col justify-between">
                        <div>
                            <div class="flex items-center gap-2 pb-3.5 border-b border-stone-100">
                                <i class="fa-regular fa-file-lines text-[#C25E00]"></i>
                                <h3 class="font-serif text-base font-bold text-stone-900">Thông tin giao dịch</h3>
                            </div>

                            <div class="py-4 border-b border-stone-100">
                                <span class="block text-xs text-stone-500 mb-1">Số tiền đã thanh toán</span>
                                <span class="text-2xl sm:text-3xl font-extrabold text-[#C25E00] tabular-nums">
                                    {{ number_format($order->total_price, 0, ',', '.') }}₫
                                </span>
                            </div>

                            <div class="pt-4 space-y-3 text-xs sm:text-sm">
                                <div>
                                    <span class="block text-xs text-stone-500">Mã đơn hàng</span>
                                    <strong class="text-stone-900 font-bold">#ORD-{{ $order->id }}</strong>
                                </div>
                                <div>
                                    <span class="block text-xs text-stone-500">Phương thức thanh toán</span>
                                    <strong class="text-stone-900 font-bold">{{ $order->payment_method_name }}</strong>
                                </div>
                                <div>
                                    <span class="block text-xs text-stone-500">Nội dung chuyển khoản</span>
                                    <strong class="text-stone-900 font-mono font-bold">{{ $memo }}</strong>
                                </div>
                                <div>
                                    <span class="block text-xs text-stone-500">Thời gian xác nhận giao dịch</span>
                                    <strong id="successPaidAt" class="text-stone-900 font-semibold">{{ $paidAtFormatted }}</strong>
                                </div>
                                <div>
                                    <span class="block text-xs text-stone-500 mb-0.5">Trạng thái thanh toán</span>
                                    <span class="inline-flex items-center gap-1.5 text-emerald-700 font-bold text-xs sm:text-sm">
                                        <i class="fa-regular fa-circle-check"></i>
                                        <span>Đã thanh toán</span>
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Khối bên phải: Thông tin đơn hàng -->
                    <div class="bg-white rounded-sm border border-stone-200/90 p-5 sm:p-6 flex flex-col justify-between">
                        <div>
                            <div class="flex items-center gap-2 pb-3.5 border-b border-stone-100">
                                <i class="fa-solid fa-utensils text-[#C25E00]"></i>
                                <h3 class="font-serif text-base font-bold text-stone-900">Thông tin đơn hàng</h3>
                            </div>

                            <div class="pt-4 space-y-3.5 text-xs sm:text-sm">
                                <div>
                                    <span class="block text-xs text-stone-500">Hình thức phục vụ</span>
                                    <strong class="text-stone-900 font-bold">{{ $order->order_style_name }}</strong>
                                </div>
                                <div>
                                    <span class="block text-xs text-stone-500">{{ $isDineIn ? 'Khách hàng' : 'Người nhận' }}</span>
                                    <strong class="text-stone-900 font-bold">{{ $order->customer_name }}</strong>
                                </div>
                                <div>
                                    <span class="block text-xs text-stone-500">{{ $isDineIn ? 'Bàn phục vụ' : 'Địa chỉ giao hàng' }}</span>
                                    <p class="text-stone-900 font-medium leading-relaxed">
                                        @if($isDineIn)
                                            {{ $order->table ? ($order->table->name . ' - ' . ($order->table->floor->name ?? 'Khu vực chính')) : 'Tại nhà hàng' }}
                                        @else
                                            {{ $order->address ?: 'Tại nhà hàng' }}
                                        @endif
                                    </p>
                                </div>
                            </div>
                        </div>

                        <div class="mt-5 pt-4 border-t border-stone-100 space-y-2 text-xs">
                            <div class="flex items-center gap-2 text-[#B45309] font-bold">
                                <i class="fa-regular fa-clock"></i>
                                <span id="successOrderStatusLabel">{{ $orderStatusLabelInitial }}</span>
                            </div>
                            <p class="text-stone-600 leading-relaxed">
                                {{ $orderGuideCopy }}
                            </p>
                            <div class="flex items-center gap-1.5 text-stone-500 pt-1">
                                <i class="fa-solid fa-phone text-[11px]"></i>
                                <span>Liên hệ nhà hàng khi cần hỗ trợ: <strong class="text-stone-700">{{ $hotline }}</strong></span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- 2 Nút hành động -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mt-6">
                    <a href="{{ route('site.home') }}"
                       class="py-3 px-5 bg-white hover:bg-stone-50 text-stone-800 border border-stone-300 font-bold text-xs sm:text-sm rounded-sm transition-colors text-center">
                        Về trang chủ
                    </a>
                    <a href="{{ $trackUrl }}"
                       class="py-3 px-5 bg-[#C25E00] hover:bg-[#A34E00] text-white font-bold text-xs sm:text-sm uppercase tracking-wider rounded-sm transition-colors text-center">
                        THEO DÕI ĐƠN HÀNG
                    </a>
                </div>
            </div>

            <!-- Footer Row -->
            <div class="mt-8 pt-5 border-t border-stone-200/80 flex flex-col sm:flex-row items-center justify-between gap-3 text-xs text-stone-500">
                @if(!$isPaidInitial)
                    <a href="{{ $trackUrl }}" class="text-stone-600 hover:text-stone-900 font-medium whitespace-nowrap inline-flex items-center gap-1.5">
                        <i class="fa-solid fa-arrow-left text-[10px]"></i>
                        <span>Xem chi tiết đơn hàng</span>
                    </a>
                @else
                    <span class="whitespace-nowrap font-medium text-stone-600">CIVILIZE Restaurant</span>
                @endif
                <span class="italic text-center">Món ăn luôn chế biến nóng sốt • Phục vụ tận tâm</span>
                <span class="whitespace-nowrap">Hotline hỗ trợ: <strong class="text-[#C25E00]">{{ $hotline }}</strong></span>
            </div>
        </div>
    </div>

    <!-- Toast copy -->
    <div id="copyToast" class="fixed bottom-6 left-1/2 -translate-x-1/2 bg-stone-900 text-white px-4 py-2 rounded-sm text-xs font-semibold hidden z-50">
        Đã sao chép!
    </div>

    <script>
        function copyText(text, message) {
            if (navigator.clipboard) {
                navigator.clipboard.writeText(text).then(function () {
                    var toast = document.getElementById('copyToast');
                    if (!toast) return;
                    toast.textContent = message || 'Đã sao chép!';
                    toast.classList.remove('hidden');
                    setTimeout(function () { toast.classList.add('hidden'); }, 2000);
                });
            }
        }

        document.addEventListener('DOMContentLoaded', function () {
            var orderId = {{ (int) $order->id }};
            var checkStatusUrl = '{{ route("api.payment.check-status", $order->id) }}';
            var renewSessionUrl = '{{ route("site.vietqr.renew", $order->id) }}';
            var isCompleted = {{ $isPaidInitial ? 'true' : 'false' }};
            var isExpired = {{ $isExpiredInitial ? 'true' : 'false' }};
            var countdownSeconds = {{ $remainingInitial }};
            var countdownTimer = null;
            var pollInterval = null;

            if (isCompleted) {
                return;
            }

            function stopAllTimers() {
                if (pollInterval) {
                    clearInterval(pollInterval);
                    pollInterval = null;
                }
                if (countdownTimer) {
                    clearInterval(countdownTimer);
                    countdownTimer = null;
                }
            }

            function renderCountdown(seconds) {
                var el = document.getElementById('vietqrCountdown');
                if (!el) return;
                var safeSec = Math.max(0, Number(seconds) || 0);
                var mins = Math.floor(safeSec / 60).toString().padStart(2, '0');
                var secs = (safeSec % 60).toString().padStart(2, '0');
                el.textContent = mins + ':' + secs;
            }

            function showSuccessState(data) {
                isCompleted = true;
                isExpired = false;
                stopAllTimers();

                if (data) {
                    var paidAtEl = document.getElementById('successPaidAt');
                    if (paidAtEl && data.paid_at_formatted) {
                        paidAtEl.textContent = data.paid_at_formatted;
                    }
                    var statusEl = document.getElementById('successOrderStatusLabel');
                    if (statusEl && data.order_status_label) {
                        statusEl.textContent = data.order_status_label;
                    }
                }

                var subtitle = document.getElementById('pageHeaderSubtitle');
                if (subtitle) {
                    subtitle.textContent = 'Giao dịch của quý khách đã được hệ thống xác nhận thành công.';
                }

                var qrImg = document.getElementById('vietqrImage');
                if (qrImg) qrImg.removeAttribute('src');

                document.getElementById('qrPendingState')?.remove();
                document.getElementById('qrExpiredState')?.remove();
                document.getElementById('qrSuccessState')?.classList.remove('hidden');
            }

            function showExpiredState() {
                if (isCompleted) return;
                isExpired = true;
                stopAllTimers();

                document.getElementById('qrPendingState')?.classList.add('hidden');
                document.getElementById('qrSuccessState')?.classList.add('hidden');
                document.getElementById('qrExpiredState')?.classList.remove('hidden');
            }

            window.checkTransactionNow = function (fromExpired) {
                if (isCompleted) return;

                var statusText = document.getElementById('paymentStatusText');
                var feedbackEl = document.getElementById(fromExpired ? 'expiredCheckFeedback' : 'pendingStatusFeedback');

                if (!fromExpired && statusText) {
                    statusText.textContent = 'Đang xác minh giao dịch...';
                }
                if (feedbackEl) {
                    feedbackEl.classList.remove('hidden');
                    feedbackEl.textContent = 'Đang kiểm tra trạng thái giao dịch từ máy chủ...';
                }

                fetch(checkStatusUrl + '?_t=' + Date.now(), {
                    headers: { 'Accept': 'application/json' },
                    cache: 'no-store'
                })
                    .then(function (res) { return res.json(); })
                    .then(function (data) {
                        if (data && data.success && data.is_paid) {
                            showSuccessState(data);
                            return;
                        }
                        if (!fromExpired && statusText) {
                            statusText.textContent = 'Đang chờ thanh toán';
                        }
                        if (feedbackEl) {
                            feedbackEl.classList.remove('hidden');
                            feedbackEl.textContent = 'Hệ thống chưa ghi nhận giao dịch thanh toán thành công cho đơn #ORD-' + orderId + '.';
                        }
                    })
                    .catch(function () {
                        if (!fromExpired && statusText) {
                            statusText.textContent = 'Đang chờ thanh toán';
                        }
                        if (feedbackEl) {
                            feedbackEl.classList.remove('hidden');
                            feedbackEl.textContent = 'Không thể kết nối máy chủ để kiểm tra. Vui lòng thử lại sau giây lát.';
                        }
                    });
            };

            window.regenerateVietQrSession = function () {
                if (isCompleted) return;
                var btn = document.getElementById('btnRenewVietQr');
                var feedbackEl = document.getElementById('expiredCheckFeedback');
                if (btn) {
                    btn.disabled = true;
                    btn.textContent = 'Đang kiểm tra giao dịch...';
                }

                // Kiểm tra trạng thái giao dịch trước khi cấp lại phiên QR
                fetch(checkStatusUrl + '?_t=' + Date.now(), {
                    headers: { 'Accept': 'application/json' },
                    cache: 'no-store'
                })
                    .then(function (res) { return res.json(); })
                    .then(function (data) {
                        if (data && data.success && data.is_paid) {
                            showSuccessState(data);
                            return;
                        }

                        return fetch(renewSessionUrl, {
                            method: 'POST',
                            headers: {
                                'Accept': 'application/json',
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': '{{ csrf_token() }}'
                            },
                            body: JSON.stringify({})
                        }).then(function (r) { return r.json(); }).then(function (renewData) {
                            if (renewData && renewData.already_paid) {
                                window.location.reload();
                            } else if (renewData && renewData.success) {
                                window.location.reload();
                            } else {
                                if (feedbackEl) {
                                    feedbackEl.classList.remove('hidden');
                                    feedbackEl.textContent = (renewData && renewData.message) || 'Không thể gia hạn phiên thanh toán cho đơn hàng này.';
                                }
                                if (btn) {
                                    btn.disabled = false;
                                    btn.textContent = 'Tiếp tục thanh toán lại';
                                }
                            }
                        });
                    })
                    .catch(function () {
                        if (btn) {
                            btn.disabled = false;
                            btn.textContent = 'Tiếp tục thanh toán lại';
                        }
                    });
            };

            if (!isExpired) {
                renderCountdown(countdownSeconds);

                countdownTimer = setInterval(function () {
                    if (isCompleted || isExpired) {
                        clearInterval(countdownTimer);
                        return;
                    }
                    countdownSeconds--;
                    if (countdownSeconds <= 0) {
                        // Kiểm tra máy chủ một lần cuối trước khi báo hết hạn
                        fetch(checkStatusUrl + '?_t=' + Date.now(), {
                            headers: { 'Accept': 'application/json' },
                            cache: 'no-store'
                        })
                            .then(function (res) { return res.json(); })
                            .then(function (data) {
                                if (data && data.success && data.is_paid) {
                                    showSuccessState(data);
                                } else {
                                    showExpiredState();
                                }
                            })
                            .catch(function () { showExpiredState(); });
                    } else {
                        renderCountdown(countdownSeconds);
                    }
                }, 1000);

                // HTTP Polling mỗi 3 giây khi đang chờ thanh toán
                pollInterval = setInterval(function () {
                    if (isCompleted || isExpired || document.hidden) return;

                    fetch(checkStatusUrl + '?_t=' + Date.now(), {
                        headers: { 'Accept': 'application/json' },
                        cache: 'no-store'
                    })
                        .then(function (res) { return res.json(); })
                        .then(function (data) {
                            if (!data || !data.success) return;
                            if (data.is_paid) {
                                showSuccessState(data);
                            } else if (typeof data.remaining_seconds === 'number') {
                                countdownSeconds = Math.max(0, data.remaining_seconds);
                                renderCountdown(countdownSeconds);
                                if (countdownSeconds <= 0) {
                                    showExpiredState();
                                }
                            }
                        })
                        .catch(function () {});
                }, 3000);
            }

            @if ($canUseDemoPaymentSimulator)
                window.triggerSimulatePayment = function () {
                    if (isCompleted) return;

                    var btn = document.getElementById('btnSimulatePayment');
                    if (btn) {
                        btn.disabled = true;
                        btn.textContent = 'Đang xác nhận giao dịch...';
                    }

                    var statusText = document.getElementById('paymentStatusText');
                    if (statusText) statusText.textContent = 'Đang xác nhận giao dịch...';

                    fetch('{{ route("api.payment.simulate-webhook") }}', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': '{{ csrf_token() }}'
                        },
                        body: JSON.stringify({
                            order_id: orderId,
                            amount: {{ (int)$order->total_price }}
                        })
                    })
                    .then(function (res) { return res.json(); })
                    .then(function (data) {
                        if (data && data.success) {
                            fetch(checkStatusUrl + '?_t=' + Date.now(), {
                                headers: { 'Accept': 'application/json' },
                                cache: 'no-store'
                            })
                                .then(function (r) { return r.json(); })
                                .then(function (statusData) { showSuccessState(statusData); })
                                .catch(function () { showSuccessState(null); });
                        } else if (btn) {
                            btn.disabled = false;
                            btn.textContent = 'Thử lại xác nhận thanh toán (Chế độ Test)';
                            if (statusText) statusText.textContent = 'Đang chờ thanh toán';
                        }
                    })
                    .catch(function () {
                        if (btn) {
                            btn.disabled = false;
                            btn.textContent = 'Thử lại xác nhận thanh toán (Chế độ Test)';
                        }
                        if (statusText) statusText.textContent = 'Đang chờ thanh toán';
                    });
                };
            @endif
        });
    </script>
</x-layout-frontend>
