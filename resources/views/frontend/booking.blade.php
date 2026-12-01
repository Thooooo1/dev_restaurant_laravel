<x-layout-frontend>
    <style>
        .font-serif-luxury {
            font-family: 'Inter', system-ui, -apple-system, sans-serif !important;
            font-weight: 800 !important;
            letter-spacing: -0.02em;
        }
        .booking-field-input {
            background-color: #FFFFFF;
            border: 1px solid #E2E8F0;
            color: #0F172A;
            font-family: 'Inter', system-ui, -apple-system, sans-serif;
            border-radius: 2px;
            font-weight: 500;
            transition: border-color 0.15s ease, box-shadow 0.15s ease;
        }
        .booking-field-input:focus {
            border-color: #D97706;
            box-shadow: 0 0 0 2px rgba(217, 119, 6, 0.15);
            outline: none;
            background-color: #FFFFFF;
        }
        .booking-field-input::placeholder {
            color: #94A3B8;
            font-weight: 300;
        }
    </style>

    @php
        $rawBookingDate = old('booking_date', date('Y-m-d'));
        try {
            $isoBookingDate = preg_match('/^\d{2}\/\d{2}\/\d{4}$/', (string) $rawBookingDate)
                ? \Carbon\Carbon::createFromFormat('d/m/Y', $rawBookingDate)->format('Y-m-d')
                : \Carbon\Carbon::parse($rawBookingDate)->format('Y-m-d');
        } catch (\Throwable $e) {
            $isoBookingDate = date('Y-m-d');
        }
        $vnBookingDate = \Carbon\Carbon::parse($isoBookingDate)->format('d/m/Y');

        $selectedBookingTime = old('booking_time', '18:30');
        $timeOptions = [];
        for ($minutes = 9 * 60; $minutes <= 21 * 60 + 30; $minutes += 30) {
            $timeOptions[] = sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
        }
        if ($selectedBookingTime && !in_array($selectedBookingTime, $timeOptions, true)) {
            $timeOptions[] = $selectedBookingTime;
            sort($timeOptions);
        }
    @endphp

    <!-- Main Booking Section -->
    <section class="min-h-[85vh] pt-6 pb-36 sm:pt-10 md:py-16 bg-[#FAF7F2] text-[#1E293B]">
        <div class="container mx-auto px-4 sm:px-6 max-w-3xl">
            
            <div class="mb-4 sm:mb-6 md:mb-8">
                <h1 class="font-serif-luxury text-2xl sm:text-4xl lg:text-[40px] font-bold text-[#1E293B] tracking-tight leading-tight">
                    Đặt Bàn Giữ Chỗ
                </h1>
            </div>

            <!-- Thông báo Thành công -->
            @if (session('success'))
                <div class="mb-5 p-3.5 rounded-none sm:rounded-sm bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs sm:text-sm flex items-start gap-2.5">
                    <div class="mt-0.5 w-4 h-4 rounded-full bg-emerald-600 text-white flex items-center justify-center text-[10px] shrink-0 font-bold">✓</div>
                    <div>
                        <h4 class="font-bold text-emerald-900 mb-0.5">Đặt bàn thành công!</h4>
                        <p class="text-emerald-700">{{ session('success') }} Bộ phận lễ tân của CIVILIZE sẽ liên hệ với bạn trong thời gian sớm nhất để xác nhận.</p>
                    </div>
                </div>
            @endif

            <!-- Thông báo Lỗi -->
            @if (isset($errors) && $errors->any())
                <div class="mb-5 p-3.5 rounded-none sm:rounded-sm bg-rose-50 border border-rose-200 text-rose-800 text-xs sm:text-sm">
                    <div class="font-bold text-rose-900 mb-1">Vui lòng kiểm tra lại thông tin:</div>
                    <ul class="list-disc list-inside space-y-0.5 text-rose-700">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <!-- Form Đặt bàn -->
            <form action="{{ route('site.booking.store') }}" method="POST" class="space-y-3 sm:space-y-4">
                @csrf
                
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 sm:gap-4">
                    <!-- Họ và tên -->
                    <div>
                        <label class="block text-xs font-medium text-stone-700 uppercase tracking-wider mb-1">
                            Họ và tên <span class="text-[#F47716]">*</span>
                        </label>
                        <input type="text" 
                               name="name" 
                               value="{{ old('name') }}"
                               placeholder="Ví dụ: Nguyễn Văn A" 
                               required 
                               class="booking-field-input w-full px-3.5 py-2 sm:py-2.5 text-sm" />
                    </div>

                    <!-- Số điện thoại -->
                    <div>
                        <label class="block text-xs font-medium text-stone-700 uppercase tracking-wider mb-1">
                            Số điện thoại <span class="text-[#F47716]">*</span>
                        </label>
                        <input type="tel" 
                               name="phone" 
                               value="{{ old('phone') }}"
                               placeholder="Ví dụ: 0964 358 394" 
                               required 
                               class="booking-field-input w-full px-3.5 py-2 sm:py-2.5 text-sm" />
                    </div>

                    <!-- Email xác nhận -->
                    <div>
                        <label class="block text-xs font-medium text-stone-700 uppercase tracking-wider mb-1">
                            Email xác nhận <span class="text-[#F47716]">*</span>
                        </label>
                        <input type="email" 
                               name="email" 
                               value="{{ old('email') }}"
                               placeholder="name@example.com" 
                               required 
                               class="booking-field-input w-full px-3.5 py-2 sm:py-2.5 text-sm" />
                    </div>

                    <!-- Số lượng khách -->
                    <div>
                        <label class="block text-xs font-medium text-stone-700 uppercase tracking-wider mb-1">
                            Số lượng khách <span class="text-[#F47716]">*</span>
                        </label>
                        <input type="number" 
                               name="number_of_people" 
                               value="{{ old('number_of_people', 2) }}"
                               min="1" 
                               max="100"
                               required 
                               class="booking-field-input w-full px-3.5 py-2 sm:py-2.5 text-sm" />
                    </div>

                    <!-- Ngày & Giờ dùng bữa: xếp 2 cột gọn trên cả điện thoại, luôn định dạng VN (dd/mm/yyyy & 24h HH:mm) -->
                    <div class="sm:col-span-2 grid grid-cols-2 gap-3 sm:gap-4">
                        <!-- Ngày dùng bữa -->
                        <div>
                            <label for="booking_date_display" class="block text-xs font-medium text-stone-700 uppercase tracking-wider mb-1">
                                Ngày dùng bữa <span class="text-[#F47716]">*</span>
                            </label>
                            <div class="relative">
                                <input type="text"
                                       id="booking_date_display"
                                       value="{{ $vnBookingDate }}"
                                       placeholder="dd/mm/yyyy"
                                       inputmode="numeric"
                                       maxlength="10"
                                       autocomplete="off"
                                       required
                                       class="booking-field-input w-full pl-3.5 pr-9 py-2 sm:py-2.5 text-sm" />
                                <input type="hidden"
                                       name="booking_date"
                                       id="booking_date_value"
                                       value="{{ $isoBookingDate }}" />
                                <input type="date"
                                       id="booking_date_picker"
                                       value="{{ $isoBookingDate }}"
                                       min="{{ date('Y-m-d') }}"
                                       max="{{ date('Y-m-d', strtotime('+60 days')) }}"
                                       aria-label="Chọn ngày từ lịch"
                                       class="absolute right-0 top-0 h-full w-9 opacity-0 cursor-pointer z-10" />
                                <span class="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 text-stone-500 text-xs">
                                    <i class="fa-regular fa-calendar"></i>
                                </span>
                            </div>
                        </div>

                        <!-- Giờ dùng bữa (24h HH:mm) -->
                        <div>
                            <label for="booking_time_select" class="block text-xs font-medium text-stone-700 uppercase tracking-wider mb-1">
                                Giờ dùng bữa <span class="text-[#F47716]">*</span>
                            </label>
                            <div class="relative">
                                <select name="booking_time"
                                        id="booking_time_select"
                                        required
                                        class="booking-field-input w-full pl-3.5 pr-8 py-2 sm:py-2.5 text-sm appearance-none cursor-pointer">
                                    @foreach ($timeOptions as $slot)
                                        <option value="{{ $slot }}" {{ $selectedBookingTime === $slot ? 'selected' : '' }}>
                                            {{ $slot }}
                                        </option>
                                    @endforeach
                                </select>
                                <span class="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 text-stone-500 text-xs">
                                    <i class="fa-regular fa-clock"></i>
                                </span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Ghi chú đặc biệt -->
                <div>
                    <label class="block text-xs font-medium text-stone-700 uppercase tracking-wider mb-1">
                        Ghi chú đặc biệt
                    </label>
                    <textarea name="note" 
                              rows="2" 
                              placeholder="Yêu cầu vị trí ngồi (phòng riêng / sảnh chung), tiệc sinh nhật, ghế em bé, set up hoa hoặc lưu ý món ăn..." 
                              class="booking-field-input w-full px-3.5 py-2 sm:py-2.5 text-sm resize-none">{{ old('note') }}</textarea>
                </div>

                <!-- Nút Bấm Chính -->
                <div class="pt-1 sm:pt-2">
                    <button type="submit" 
                            class="w-full py-3.5 sm:py-4 rounded-none sm:rounded-sm bg-stone-900 hover:bg-[#C25E00] text-white font-bold text-xs uppercase tracking-[0.2em] transition-all duration-200 shadow-sm hover:shadow-md cursor-pointer">
                        Xác Nhận Đặt Bàn Ngay
                    </button>
                </div>
            </form>

            <!-- Dòng cam kết -->
            <div class="mt-3 sm:mt-4 text-center">
                <p class="text-xs text-stone-500 font-light">
                    Nhà hàng sẽ liên hệ xác nhận trong vòng 15 phút qua điện thoại.
                </p>
            </div>

        </div>
    </section>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            var displayInput = document.getElementById('booking_date_display');
            var hiddenInput = document.getElementById('booking_date_value');
            var pickerInput = document.getElementById('booking_date_picker');

            if (!displayInput || !hiddenInput || !pickerInput) return;

            function isoToVn(iso) {
                var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(iso || '');
                return m ? (m[3] + '/' + m[2] + '/' + m[1]) : '';
            }

            function vnToIso(vn) {
                var m = /^(\d{2})\/(\d{2})\/(\d{4})$/.exec((vn || '').trim());
                if (!m) return null;
                var d = parseInt(m[1], 10);
                var mo = parseInt(m[2], 10);
                var y = parseInt(m[3], 10);
                var dt = new Date(y, mo - 1, d);
                if (dt.getFullYear() !== y || dt.getMonth() !== mo - 1 || dt.getDate() !== d) return null;
                return m[3] + '-' + m[2] + '-' + m[1];
            }

            pickerInput.addEventListener('change', function () {
                if (!pickerInput.value) return;
                hiddenInput.value = pickerInput.value;
                displayInput.value = isoToVn(pickerInput.value);
            });

            displayInput.addEventListener('input', function () {
                var digits = displayInput.value.replace(/\D/g, '').slice(0, 8);
                var formatted = digits;
                if (digits.length > 4) {
                    formatted = digits.slice(0, 2) + '/' + digits.slice(2, 4) + '/' + digits.slice(4);
                } else if (digits.length > 2) {
                    formatted = digits.slice(0, 2) + '/' + digits.slice(2);
                }
                if (displayInput.value !== formatted) {
                    displayInput.value = formatted;
                }
                var iso = vnToIso(formatted);
                if (iso) {
                    hiddenInput.value = iso;
                    pickerInput.value = iso;
                }
            });

            displayInput.addEventListener('blur', function () {
                var iso = vnToIso(displayInput.value);
                if (iso) {
                    hiddenInput.value = iso;
                    pickerInput.value = iso;
                } else if (hiddenInput.value) {
                    displayInput.value = isoToVn(hiddenInput.value);
                }
            });
        });
    </script>
</x-layout-frontend>
