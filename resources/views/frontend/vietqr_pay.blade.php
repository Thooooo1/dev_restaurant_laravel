<x-layout-frontend>
    <div class="bg-[#FAF8F5] min-h-screen py-10 sm:py-14">
        <div class="container mx-auto px-4 sm:px-6 max-w-5xl">
            <!-- Header -->
            <div class="text-center mb-8 sm:mb-10">
                <span class="block text-[11px] font-bold uppercase tracking-[0.2em] text-[#C25E00] mb-1.5">
                    CIVILIZE RESTAURANT
                </span>
                <h1 class="font-serif text-2xl sm:text-3xl font-bold text-stone-900 tracking-tight">
                    Thanh toán đơn hàng
                </h1>
                <p class="text-xs sm:text-sm text-stone-600 mt-1.5 max-w-lg mx-auto">
                    Hoàn tất thanh toán để nhà hàng tiếp nhận yêu cầu của quý khách.
                </p>
            </div>

            <!-- Main 2-Column Payment Layout -->
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 lg:gap-8 items-stretch">
                <!-- Left Column: QR Code / Result State -->
                <div class="lg:col-span-6 bg-white rounded-none sm:rounded-sm border border-stone-200/90 p-6 sm:p-8 flex flex-col justify-between text-center">
                    <!-- State 1: Pending QR Scan -->
                    <div id="qrPendingState" class="flex-1 flex flex-col items-center justify-between">
                        <div class="w-full">
                            <h2 class="font-serif text-lg sm:text-xl font-bold text-stone-900">
                                Quét mã thanh toán
                            </h2>
                            <p class="text-xs text-stone-500 mt-1 mb-4">
                                Sử dụng ứng dụng ngân hàng hoặc ví điện tử
                            </p>

                            <div class="flex justify-center">
                                <img src="{{ $qrUrl }}"
                                     alt="Mã VietQR thanh toán"
                                     id="vietqrImage"
                                     class="w-[260px] h-[260px] object-contain mx-auto">
                            </div>
                        </div>

                        <div class="w-full mt-5">
                            <div class="flex items-center justify-center gap-1.5 text-xs text-stone-600 font-medium">
                                <i class="fa-regular fa-clock text-[#C25E00]"></i>
                                <span>Thời gian còn lại:</span>
                                <span id="vietqrCountdown" class="font-mono font-bold text-[#C25E00]">03:00</span>
                            </div>

                            <div class="w-full border-t border-stone-100 my-4"></div>

                            <div id="paymentStatusIndicator" class="flex items-center justify-center gap-2 text-xs sm:text-sm font-medium text-[#C25E00]">
                                <span class="inline-block w-2 h-2 rounded-full bg-[#C25E00] animate-pulse"></span>
                                <span id="paymentStatusText">Đang chờ thanh toán</span>
                            </div>

                            @php
                                $canUseDemoPaymentSimulator = config('payment.mode', 'production') === 'demo' && !app()->environment('production');
                            @endphp
                            @if ($canUseDemoPaymentSimulator)
                                <button type="button"
                                        id="btnSimulatePayment"
                                        onclick="triggerSimulatePayment()"
                                        class="mt-4 w-full py-2.5 px-4 bg-stone-100 hover:bg-stone-200 text-stone-800 border border-stone-200 font-semibold rounded-none sm:rounded-sm transition-colors cursor-pointer text-xs">
                                    Xác nhận đã thanh toán (Chế độ Test)
                                </button>
                            @endif
                        </div>
                    </div>

                    <!-- State 2: Payment Success (Replaces entire QR & countdown area) -->
                    <div id="qrSuccessState" class="hidden flex-1 flex flex-col items-center justify-center py-10 px-4 text-center">
                        <div class="w-14 h-14 rounded-full bg-emerald-50 border border-emerald-200 text-emerald-700 flex items-center justify-center text-xl mb-4">
                            <i class="fa-solid fa-check"></i>
                        </div>
                        <h2 class="font-serif text-xl sm:text-2xl font-bold text-stone-900">
                            Thanh toán thành công!
                        </h2>
                        <p class="text-xs sm:text-sm text-stone-600 mt-2 max-w-xs leading-relaxed">
                            Hệ thống đã xác nhận thanh toán cho đơn hàng #{{ $order->id }} với số tiền
                            <strong class="text-stone-900">{{ number_format($order->total_price, 0, ',', '.') }}₫</strong>.
                        </p>
                        <p class="text-xs text-stone-500 mt-4">
                            Đang chuyển sang trang hoàn tất...
                        </p>
                    </div>

                    <!-- State 3: QR Expired -->
                    <div id="qrExpiredState" class="hidden flex-1 flex flex-col items-center justify-center py-10 px-4 text-center">
                        <div class="w-14 h-14 rounded-full bg-amber-50 border border-amber-200 text-[#C25E00] flex items-center justify-center text-xl mb-4">
                            <i class="fa-regular fa-clock"></i>
                        </div>
                        <h2 class="font-serif text-xl font-bold text-stone-900">
                            Mã QR đã hết hạn
                        </h2>
                        <p class="text-xs sm:text-sm text-stone-600 mt-2 max-w-xs leading-relaxed">
                            Thời gian hiệu lực của mã thanh toán đã kết thúc. Vui lòng tạo lại mã mới để tiếp tục thanh toán.
                        </p>
                        <button type="button"
                                onclick="window.regenerateVietQrSession()"
                                class="mt-5 px-5 py-2.5 bg-[#C25E00] hover:bg-[#A34E00] text-white text-xs font-bold uppercase tracking-wider rounded-none sm:rounded-sm transition-colors cursor-pointer">
                            Tạo lại mã QR
                        </button>
                    </div>
                </div>

                <!-- Right Column: Order & Transfer Details -->
                <div class="lg:col-span-6 bg-white rounded-none sm:rounded-sm border border-stone-200/90 p-6 sm:p-8 flex flex-col justify-between">
                    <div>
                        <div class="flex items-center justify-between pb-4 border-b border-stone-100">
                            <h2 class="font-serif text-base sm:text-lg font-bold text-stone-900">
                                Thông tin đơn hàng
                            </h2>
                            <span class="text-xs sm:text-sm font-mono font-semibold text-stone-500">#{{ $order->id }}</span>
                        </div>

                        <!-- Prominent Payment Amount -->
                        <div class="py-5 border-b border-stone-100">
                            <span class="block text-xs text-stone-500 mb-1.5">Số tiền cần thanh toán</span>
                            <span class="text-3xl sm:text-4xl font-extrabold text-[#C25E00] tracking-tight tabular-nums">
                                {{ number_format($order->total_price, 0, ',', '.') }}₫
                            </span>
                        </div>

                        <!-- Bank Details -->
                        <div class="pt-5 space-y-4">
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
                                            class="px-3 py-1 bg-stone-50 hover:bg-stone-100 border border-stone-200 rounded-none sm:rounded-sm text-xs font-semibold text-stone-700 transition-colors cursor-pointer whitespace-nowrap shrink-0">
                                        Sao chép
                                    </button>
                                </div>
                            </div>

                            <!-- Transfer Memo Box -->
                            <div class="p-4 bg-[#FAF8F5] border border-stone-200/90 rounded-none sm:rounded-sm flex items-center justify-between gap-4">
                                <div class="min-w-0">
                                    <span class="block text-xs text-stone-500 mb-0.5">Nội dung chuyển khoản</span>
                                    <span class="text-base sm:text-lg font-bold text-stone-900 font-mono tracking-wide" id="memoText">{{ $memo }}</span>
                                </div>
                                <button type="button"
                                        onclick="copyText('{{ $memo }}', 'Đã sao chép nội dung chuyển khoản!')"
                                        class="px-3.5 py-1.5 bg-white hover:bg-stone-50 border border-stone-300 rounded-none sm:rounded-sm text-xs font-semibold text-stone-800 transition-colors cursor-pointer whitespace-nowrap shrink-0 inline-flex items-center gap-1.5">
                                    <i class="fa-regular fa-copy text-stone-500"></i>
                                    <span>Sao chép</span>
                                </button>
                            </div>

                            <p class="text-[11px] sm:text-xs text-stone-500 leading-relaxed">
                                Vui lòng chuyển khoản đúng số tiền và nội dung để giao dịch được đối chiếu chính xác.
                            </p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Footer Row -->
            <div class="mt-6 pt-5 border-t border-stone-200/80 flex flex-col sm:flex-row items-center justify-between gap-3 text-xs text-stone-500">
                <a href="{{ route('site.cart') }}" class="text-stone-600 hover:text-stone-900 font-medium whitespace-nowrap">
                    ← Quay lại giỏ hàng
                </a>
                <span class="italic text-center">Món ăn luôn chế biến nóng sốt • Phục vụ tận tâm</span>
                <span class="whitespace-nowrap">Hotline hỗ trợ: <strong class="text-[#C25E00]">0338 990 538</strong></span>
            </div>
        </div>
    </div>

    <!-- Toast copy -->
    <div id="copyToast" class="fixed bottom-6 left-1/2 -translate-x-1/2 bg-stone-900 text-white px-4 py-2 rounded-full text-xs font-semibold hidden z-50 transition-opacity">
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
            var orderId = {{ $order->id }};
            var checkStatusUrl = '{{ route("api.payment.check-status", $order->id) }}';
            var thanksUrl = '{{ route("site.thanks") }}';
            var isCompleted = {{ $order->isPaid() ? 'true' : 'false' }};
            var countdownTimer = null;
            var pollInterval = null;

            function showSuccessState() {
                isCompleted = true;
                if (pollInterval) clearInterval(pollInterval);
                if (countdownTimer) clearInterval(countdownTimer);

                document.getElementById('qrPendingState')?.classList.add('hidden');
                document.getElementById('qrExpiredState')?.classList.add('hidden');
                document.getElementById('qrSuccessState')?.classList.remove('hidden');

                setTimeout(function () {
                    window.location.href = thanksUrl;
                }, 2000);
            }

            function showExpiredState() {
                if (isCompleted) return;
                if (pollInterval) clearInterval(pollInterval);
                if (countdownTimer) clearInterval(countdownTimer);

                document.getElementById('qrPendingState')?.classList.add('hidden');
                document.getElementById('qrSuccessState')?.classList.add('hidden');
                document.getElementById('qrExpiredState')?.classList.remove('hidden');
            }

            window.regenerateVietQrSession = function () {
                fetch(checkStatusUrl + '?_t=' + Date.now(), {
                    headers: { 'Accept': 'application/json' },
                    cache: 'no-store'
                })
                    .then(function (res) { return res.json(); })
                    .then(function (data) {
                        if (data && data.success && data.is_paid) {
                            showSuccessState();
                        } else {
                            window.location.reload();
                        }
                    })
                    .catch(function () {
                        window.location.reload();
                    });
            };

            if (isCompleted) {
                showSuccessState();
                return;
            }

            // Countdown 3 phút (180s)
            var countdownSeconds = 180;
            var countdownEl = document.getElementById('vietqrCountdown');
            countdownTimer = setInterval(function () {
                if (isCompleted) {
                    clearInterval(countdownTimer);
                    return;
                }
                countdownSeconds--;
                if (countdownSeconds <= 0) {
                    showExpiredState();
                } else if (countdownEl) {
                    var mins = Math.floor(countdownSeconds / 60).toString().padStart(2, '0');
                    var secs = (countdownSeconds % 60).toString().padStart(2, '0');
                    countdownEl.textContent = mins + ':' + secs;
                }
            }, 1000);

            // Polling kiểm tra trạng thái thanh toán từ máy chủ mỗi 3 giây
            pollInterval = setInterval(function () {
                if (isCompleted) return;

                fetch(checkStatusUrl, { headers: { 'Accept': 'application/json' } })
                    .then(function (res) { return res.json(); })
                    .then(function (data) {
                        if (data && data.success && data.is_paid) {
                            showSuccessState();
                        }
                    })
                    .catch(function () {});
            }, 3000);

            @if ($canUseDemoPaymentSimulator)
                // Kích hoạt xác nhận giả lập thủ công chỉ trên môi trường kiểm thử / demo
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
                            showSuccessState();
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
