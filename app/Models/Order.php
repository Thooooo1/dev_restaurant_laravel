<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
class Order extends Model
{
    use SoftDeletes;
    protected $table ='order';

    public const DELIVERY_WAITING = 'waiting';
    public const DELIVERY_PICKED_UP = 'picked_up';
    public const DELIVERY_DELIVERING = 'delivering';
    public const DELIVERY_DELIVERED = 'delivered';
    public const DELIVERY_FAILED = 'failed';

    public const PAYMENT_PENDING = 'pending';
    public const PAYMENT_PAID = 'paid';
    public const PAYMENT_FAILED = 'failed';
    public const PAYMENT_REFUNDED = 'refunded';

    // Định nghĩa 4 kênh nghiệp vụ rõ ràng (Channel Taxonomy)
    public const CHANNEL_DINE_IN = 'dine_in';       // Dùng bữa tại bàn (table_id != null)
    public const CHANNEL_POS = 'pos';               // Bán trực tiếp tại quầy POS
    public const CHANNEL_TAKEAWAY = 'takeaway';     // Khách đặt mang về
    public const CHANNEL_DELIVERY = 'delivery';     // Giao hàng tận nơi
    public const CHANNEL_UNKNOWN = 'unknown';       // Không xác định / Dữ liệu bất thường

    public const STYLE_DELIVERY = 1;  // Giao hàng
    public const STYLE_POS = 2;       // Tại quầy
    public const STYLE_TAKEAWAY = 3;  // Mang về
    
    protected $fillable = [
        'user_id',
        'name',
        'email',
        'phone',
        'number_of_guests',
        'address',
        'shipper_name',
        'shipper_phone',
        'delivery_status',
        'picked_up_at',
        'delivered_at',
        'delivery_note',
        'created_by',
        'updated_by',
        'status',
        'note',
        'channel',
        'orderStyle',
        'table_id',
        'order_turn',
        'payment_method',
        'payment_status',
        'paid_at',
        'revenue_recognized_at',
        'total_price',
    ];

    protected static function booted(): void
    {
        static::creating(function ($order) {
            if ($order->email === null) {
                $order->email = '';
            }
            if ($order->delivery_status === null && empty($order->table_id)) {
                $order->delivery_status = self::DELIVERY_WAITING;
            }
        });
    }

    protected $casts = [
        'picked_up_at' => 'datetime',
        'delivered_at' => 'datetime',
        'paid_at' => 'datetime',
        'revenue_recognized_at' => 'datetime',
    ];

    public function setPaymentMethodAttribute($value): void
    {
        if (is_numeric($value)) {
            $this->attributes['payment_method'] = (int) $value;
            return;
        }

        $str = strtolower((string) $value);
        if (in_array($str, ['vietqr', 'bank', 'transfer', 'qr', 'momo'])) {
            $this->attributes['payment_method'] = \App\Enums\PaymentMethod::VIETQR;
        } elseif (in_array($str, ['card', 'pos', 'the'])) {
            $this->attributes['payment_method'] = \App\Enums\PaymentMethod::CARD;
        } else {
            $this->attributes['payment_method'] = \App\Enums\PaymentMethod::CASH;
        }
    }

    public function getPaymentStatusLabelAttribute(): string
    {
        return match($this->payment_status) {
            self::PAYMENT_PAID => 'Đã thanh toán',
            self::PAYMENT_FAILED => 'Thanh toán thất bại',
            self::PAYMENT_REFUNDED => 'Đã hoàn tiền',
            default => 'Chưa thanh toán'
        };
    }

    public function getDeliveryStatusLabelAttribute(): string
    {
        return match($this->delivery_status) {
            'picked_up' => 'Shipper đã nhận hàng',
            'delivering' => 'Đang giao hàng',
            'delivered' => 'Đã giao thành công',
            'failed' => 'Giao hàng thất bại',
            default => 'Chờ phân công shipper'
        };
    }

    public function getStatusLabelAttribute(): string
    {
        return \App\Enums\OrderStatus::getLabel((int)$this->status, (bool)$this->table_id);
    }

    public function orderDetails()
    {
        return $this->hasMany(Orderdetail::class, 'order_id');
    }
    
    public function user()
    {
        return $this->belongsTo(User::class, 'user_id')->withTrashed();
    }
    
    public function table()
    {
        return $this->belongsTo(Table::class, 'table_id');
    }

    public function itemLogs()
    {
        return $this->hasMany(OrderItemLog::class, 'order_id')->orderBy('id', 'desc');
    }

    public function deliveryLogs()
    {
        return $this->hasMany(OrderDeliveryLog::class, 'order_id')->orderBy('id', 'desc');
    }

    public function paymentTransactions()
    {
        return $this->hasMany(PaymentTransaction::class, 'order_id')->orderBy('id', 'desc');
    }

    /**
     * Scope lấy các đơn hàng đang hoạt động tại bàn (status = PENDING hoặc PROCESSING)
     */
    public function scopeActiveForTable($query, $tableId)
    {
        return $query->where('table_id', $tableId)
            ->whereNull('deleted_at')
            ->whereIn('status', [\App\Enums\OrderStatus::PENDING, \App\Enums\OrderStatus::PROCESSING]);
    }

    /**
     * Helper tìm đơn hàng active duy nhất của bàn
     */
    public static function findActiveForTable($tableId): ?self
    {
        return static::activeForTable($tableId)->latest('id')->first();
    }

    /**
     * Phân loại hình thức nghiệp vụ đơn hàng (Single Source of Truth - 4 kênh rõ ràng)
     */
    public function getChannelAttribute(): string
    {
        return $this->getChannel();
    }

    public function getChannel(): string
    {
        // 1. Ưu tiên giá trị channel được lưu tường minh trong cơ sở dữ liệu
        if (!empty($this->attributes['channel'])) {
            return (string)$this->attributes['channel'];
        }

        // Kênh 1: Dùng bữa tại bàn (Dine-in)
        if (!empty($this->table_id)) {
            return self::CHANNEL_DINE_IN;
        }

        $style = (int)($this->orderStyle ?? 0);
        $addr = trim((string)($this->address ?? ''));
        $name = trim((string)($this->name ?? ''));

        // Kênh 2: Bán tại quầy POS trực tiếp (POS Counter)
        if ($style === self::STYLE_POS) {
            return self::CHANNEL_POS;
        }

        // Kênh 3: Đặt mang về (Takeaway)
        if ($style === self::STYLE_TAKEAWAY) {
            return self::CHANNEL_TAKEAWAY;
        }

        // Kênh 4: Giao hàng tận nơi (Delivery)
        if ($style === self::STYLE_DELIVERY) {
            return self::CHANNEL_DELIVERY;
        }

        // Fallback duy nhất cho bản ghi cũ (không suy đoán lung tung từ chuỗi người dùng gõ vào địa chỉ)
        if ($addr === 'Tại quán' || $name === 'Khách POS') {
            return self::CHANNEL_POS;
        }

        if (!empty($addr) && $addr !== 'Tại quán' && !empty($this->phone)) {
            return self::CHANNEL_DELIVERY;
        }

        // Trường hợp đơn hàng bất thường / thiếu thông tin cơ bản
        return self::CHANNEL_UNKNOWN;
    }

    public function isDineIn(): bool
    {
        return $this->getChannel() === self::CHANNEL_DINE_IN;
    }

    public function isPos(): bool
    {
        return $this->getChannel() === self::CHANNEL_POS;
    }

    public function isTakeaway(): bool
    {
        return $this->getChannel() === self::CHANNEL_TAKEAWAY;
    }

    public function isDelivery(): bool
    {
        return $this->getChannel() === self::CHANNEL_DELIVERY || ($this->delivery_status !== null && !$this->isDineIn() && !$this->isTakeaway() && !$this->isPos());
    }

    /**
     * Kiểm tra đơn hàng có dùng phương thức thanh toán trực tuyến trả trước (VietQR) hay không
     */
    public function isPrepaidOnlinePayment(): bool
    {
        $info = \App\Enums\PaymentMethod::getInfo($this->payment_method);
        return ($info['code'] ?? '') === 'vietqr';
    }

    /**
     * Tổng hợp nhãn & mô tả trạng thái xử lý đơn hàng thực tế cho giao diện khách hàng
     * (tách bạch rõ với trạng thái thanh toán, đồng bộ giữa trang thanh toán VietQR, Chi tiết đơn và POS)
     */
    public function getCustomerStatusSummaryAttribute(): array
    {
        $orderStatus = (int) $this->status;
        $isPaid = $this->isPaid();
        $isPrepaid = $this->isPrepaidOnlinePayment();

        if ($orderStatus === \App\Enums\OrderStatus::CANCELLED) {
            return [
                'label' => 'Đã hủy',
                'desc' => 'Đơn hàng đã được hủy.',
            ];
        }

        if ($this->isDineIn()) {
            return match ($orderStatus) {
                \App\Enums\OrderStatus::PENDING => [
                    'label' => 'Chờ xác nhận',
                    'desc' => 'Yêu cầu gọi món tại bàn đang chờ nhân viên tiếp nhận.',
                ],
                \App\Enums\OrderStatus::PROCESSING => [
                    'label' => 'Đang phục vụ tại bàn',
                    'desc' => 'Bếp đang chế biến món ăn và nhân viên phục vụ tại bàn.',
                ],
                default => [
                    'label' => 'Hoàn tất dùng bữa',
                    'desc' => 'Đơn hàng dùng bữa tại bàn đã hoàn tất.',
                ],
            };
        }

        if ($this->isTakeaway() || $this->isPos()) {
            if ($isPrepaid && !$isPaid && $orderStatus === \App\Enums\OrderStatus::PENDING) {
                return [
                    'label' => 'Chờ thanh toán',
                    'desc' => 'Vui lòng hoàn tất thanh toán để nhà hàng tiếp nhận và chuẩn bị món.',
                ];
            }

            return match ($orderStatus) {
                \App\Enums\OrderStatus::COMPLETED => [
                    'label' => 'Đã hoàn tất',
                    'desc' => 'Đơn hàng đã được bàn giao hoàn tất cho quý khách.',
                ],
                \App\Enums\OrderStatus::PROCESSING => [
                    'label' => 'Đang chuẩn bị món',
                    'desc' => 'Nhà bếp đang chuẩn bị món ăn để bàn giao cho quý khách.',
                ],
                default => [
                    'label' => 'Chờ xác nhận',
                    'desc' => 'Nhà hàng đã tiếp nhận đơn hàng và đang xác nhận với nhà bếp.',
                ],
            };
        }

        // Giao hàng tận nơi (Delivery)
        if ($isPrepaid && !$isPaid && $orderStatus === \App\Enums\OrderStatus::PENDING && $this->payment_status !== self::PAYMENT_REFUNDED) {
            return [
                'label' => 'Chờ thanh toán',
                'desc' => 'Vui lòng hoàn tất thanh toán để nhà hàng xác nhận và chuẩn bị đơn hàng.',
            ];
        }

        $delivStatus = $this->delivery_status ?? self::DELIVERY_WAITING;

        if ($delivStatus === self::DELIVERY_FAILED) {
            return [
                'label' => 'Giao hàng thất bại',
                'desc' => $this->delivery_note ?: 'Nhân viên giao hàng không liên lạc được với người nhận.',
            ];
        }

        if ($orderStatus === \App\Enums\OrderStatus::COMPLETED || $delivStatus === self::DELIVERY_DELIVERED) {
            return [
                'label' => 'Giao hàng thành công',
                'desc' => 'Đơn hàng đã được giao thành công. Chúc quý khách ngon miệng!',
            ];
        }

        if ($delivStatus === self::DELIVERY_DELIVERING) {
            return [
                'label' => 'Đang giao hàng',
                'desc' => 'Nhân viên giao hàng đang trên đường giao đơn hàng đến bạn.',
            ];
        }

        if ($delivStatus === self::DELIVERY_PICKED_UP) {
            return [
                'label' => 'Đã nhận hàng',
                'desc' => 'Nhân viên giao hàng đã tiếp nhận món từ nhà hàng.',
            ];
        }

        if ($orderStatus === \App\Enums\OrderStatus::PROCESSING) {
            return [
                'label' => 'Đang chuẩn bị món',
                'desc' => 'Nhà hàng đã xác nhận và đầu bếp đang chế biến món ăn.',
            ];
        }

        return [
            'label' => 'Chờ xác nhận',
            'desc' => 'Nhà hàng đã tiếp nhận đơn hàng và đang xác nhận với nhà bếp.',
        ];
    }

    /**
     * Nhãn tiến trình giao hàng thân thiện với khách hàng (không dùng thuật ngữ "Shipper")
     */
    public function getCustomerDeliveryStatusLabelAttribute(): string
    {
        if ($this->isPrepaidOnlinePayment() && !$this->isPaid() && (int)$this->status === \App\Enums\OrderStatus::PENDING) {
            return 'Chờ thanh toán';
        }

        return match ($this->delivery_status) {
            self::DELIVERY_PICKED_UP => 'Đã nhận hàng',
            self::DELIVERY_DELIVERING => 'Đang giao hàng',
            self::DELIVERY_DELIVERED => 'Giao hàng thành công',
            self::DELIVERY_FAILED => 'Giao hàng thất bại',
            default => (int)$this->status === \App\Enums\OrderStatus::PROCESSING ? 'Đang chuẩn bị món' : 'Chờ xác nhận',
        };
    }

    /**
     * Bàn giao món cho khách mang về (Takeaway Handover)
     * Tại thời điểm này đơn mới chuyển COMPLETED và chính thức ghi nhận doanh thu (Accrual Fulfillment)
     */
    public function markAsHandedOver(?int $actorId = null, ?string $note = null): void
    {
        if (!$this->isTakeaway() && !$this->isPos()) {
            throw new \DomainException('Thao tác bàn giao trực tiếp chỉ áp dụng cho đơn mang về hoặc tại quầy.');
        }

        if ($this->payment_status !== self::PAYMENT_PAID) {
            throw new \DomainException('Đơn hàng chưa thanh toán, không thể bàn giao món.');
        }

        $this->status = \App\Enums\OrderStatus::COMPLETED;
        $this->revenue_recognized_at = $this->revenue_recognized_at ?: now();
        if ($actorId) {
            $this->updated_by = $actorId;
        }
        $handoverNote = 'Đã bàn giao món cho khách' . ($note ? ": {$note}" : '');
        $this->delivery_note = ($this->delivery_note ? $this->delivery_note . ' | ' : '') . $handoverNote;
        $this->save();
    }

    /**
     * Kiểm tra đơn hàng đã thực sự được thanh toán / thu tiền hay chưa
     */
    public function isPaid(): bool
    {
        if ($this->payment_status === self::PAYMENT_REFUNDED || $this->payment_status === self::PAYMENT_FAILED) {
            return false;
        }

        // Đơn giao hàng thất bại (failed): Tiền khách đã trả (nếu có qua VietQR) bị chuyển sang khoản tạm thu chờ xử lý/hoàn tiền, không tính là doanh thu bán hàng thực hiện
        if ($this->delivery_status === self::DELIVERY_FAILED) {
            return false;
        }

        // Khi có payment_status: Trạng thái thanh toán là nguồn sự thật tuyệt đối
        if ($this->payment_status !== null) {
            return $this->payment_status === self::PAYMENT_PAID;
        }

        // Fallback duy nhất cho các bản ghi cũ chưa có payment_status
        if ((int)$this->status === \App\Enums\OrderStatus::COMPLETED) {
            return true;
        }

        // Đơn hàng đang xử lý trực tuyến (VietQR/Momo) đối với bản ghi cũ
        $pm = (string)$this->payment_method;
        if (in_array($pm, [2, '2', 'VietQR', 'vietqr', 'Momo', 'momo'])) {
            return (int)$this->status >= \App\Enums\OrderStatus::PROCESSING;
        }

        return false;
    }

    /**
     * Scope 1: Tổng tiền đã từng thu (Gross Cash Collection)
     * Đo lường toàn bộ dòng tiền từng chảy vào tài khoản ngân hàng hoặc quỹ tiền mặt (kể cả khoản sau này bị hoàn)
     */
    public function scopeGrossCollected($query)
    {
        return $query->where(function ($q) {
            $q->whereIn('payment_status', [self::PAYMENT_PAID, self::PAYMENT_REFUNDED])
              ->orWhereNotNull('paid_at');
        });
    }

    /**
     * Scope 2: Dòng tiền thực thu ròng (Net Cash Collection)
     * Tiền thực thu sau khi đã trừ đi các khoản hoàn tiền thành công và loại trừ đơn giao thất bại
     */
    public function scopeNetCollected($query)
    {
        return $query->where('payment_status', self::PAYMENT_PAID)
            ->where(function ($q) {
                $q->whereNull('delivery_status')
                  ->orWhere('delivery_status', '!=', self::DELIVERY_FAILED);
            });
    }

    /**
     * Bí danh tương thích ngược cho Net Cash Collection
     */
    public function scopeCollected($query)
    {
        return $this->scopeNetCollected($query);
    }

    /**
     * Scope 3: Doanh thu bán hàng gộp (Gross Revenue)
     * Tổng giá trị hàng hóa/dịch vụ đã hoàn tất nghĩa vụ cung cấp (chưa trừ khoản hoàn tiền)
     */
    public function scopeGrossRevenue($query)
    {
        return $query->whereNotNull('revenue_recognized_at')
            ->where(function ($q) {
                $q->whereNull('delivery_status')
                  ->orWhere('delivery_status', '!=', self::DELIVERY_FAILED);
            });
    }

    /**
     * Scope 4: Doanh thu thuần ghi nhận (Net Accrual Revenue)
     * Doanh thu thực hiện sau khi loại bỏ hoàn toàn đơn hoàn tiền và đơn giao hàng thất bại
     */
    public function scopeRevenueRecognized($query)
    {
        return $query->where('payment_status', self::PAYMENT_PAID)
            ->whereNotNull('revenue_recognized_at')
            ->where('status', '!=', \App\Enums\OrderStatus::CANCELLED)
            ->where(function ($q) {
                $q->whereNull('delivery_status')
                  ->orWhere('delivery_status', '!=', self::DELIVERY_FAILED);
            });
    }

    /**
     * Bí danh cho Net Accrual Revenue
     */
    public function scopeNetRevenue($query)
    {
        return $this->scopeRevenueRecognized($query);
    }

    /**
     * Scope chỉ lọc các đơn hàng đã thực sự ghi nhận doanh thu (hỗ trợ tương thích ngược cho dữ liệu cũ)
     */
    public function scopePaid($query)
    {
        return $query->where(function ($main) {
            // Nhánh 1: Bản ghi chuẩn có revenue_recognized_at
            $main->where(function ($modern) {
                $modern->where('payment_status', self::PAYMENT_PAID)
                       ->whereNotNull('revenue_recognized_at')
                       ->where(function ($d) {
                           $d->whereNull('delivery_status')
                             ->orWhere('delivery_status', '!=', self::DELIVERY_FAILED);
                       });
            })
            // Nhánh 2: Bản ghi tương thích ngược (chưa có revenue_recognized_at)
            ->orWhere(function ($legacy) {
                $legacy->whereNull('revenue_recognized_at')
                       ->where(function ($ch) {
                           // Đơn tại bàn hoặc tại quầy đã COMPLETED
                           $ch->where(function ($dinePos) {
                               $dinePos->where(function ($t) {
                                   $t->whereNotNull('table_id')
                                     ->orWhere('address', 'Tại quán')
                                     ->orWhere('name', 'Khách POS');
                               })->where('status', \App\Enums\OrderStatus::COMPLETED)
                                 ->where(function ($p) {
                                     $p->where('payment_status', self::PAYMENT_PAID)
                                       ->orWhereNull('payment_status');
                                 });
                           })
                           // Đơn giao hàng đã DELIVERED hoặc đơn bất kỳ đã hoàn tất COMPLETED
                           ->orWhere(function ($deliv) {
                               $deliv->where(function ($d) {
                                   $d->where('delivery_status', self::DELIVERY_DELIVERED)
                                     ->orWhere('status', \App\Enums\OrderStatus::COMPLETED);
                               })->where(function ($p) {
                                   $p->where('payment_status', self::PAYMENT_PAID)
                                     ->orWhereNull('payment_status');
                               });
                           });
                       });
            });
        })->where(function ($w) {
            $w->where('payment_status', '!=', self::PAYMENT_REFUNDED)
              ->orWhereNull('payment_status');
        })->where('status', '!=', \App\Enums\OrderStatus::CANCELLED);
    }

    /**
     * Xử lý hoàn tiền cho đơn hàng (đơn VietQR giao thất bại hoặc hủy sau khi đã chuyển khoản)
     */
    public function markAsRefunded(?string $reason = null, ?string $refundTxCode = null): void
    {
        if (!$this->isPaid() && $this->payment_status !== self::PAYMENT_PAID) {
            throw new \DomainException('Đơn hàng chưa ghi nhận thanh toán, không thể thực hiện hoàn tiền.');
        }

        $this->payment_status = self::PAYMENT_REFUNDED;
        $this->revenue_recognized_at = null; // Huỷ ghi nhận doanh thu khi hoàn tiền
        $refundNote = 'Hoàn tiền' . ($refundTxCode ? " (Mã GD hoàn: {$refundTxCode})" : '') . ($reason ? ": {$reason}" : '');
        $this->delivery_note = ($this->delivery_note ? $this->delivery_note . ' | ' : '') . $refundNote;
        $this->save();

        // Ghi nhật ký giao dịch hoàn tiền vào PaymentTransaction
        \App\Models\PaymentTransaction::create([
            'order_id' => $this->id,
            'reference_code' => $refundTxCode ?: ('REFUND_' . $this->id . '_' . time()),
            'amount' => (int) $this->total_price,
            'content' => $refundNote,
            'gateway' => (string)($this->payment_method ?: 'vietqr'),
            'status' => 'refunded',
            'raw_payload' => json_encode([
                'action' => 'refund',
                'order_id' => $this->id,
                'reason' => $reason,
                'refund_tx' => $refundTxCode,
                'timestamp' => now()->toIso8601String(),
            ]),
            'created_at' => now(),
        ]);
    }

    /**
     * Xác nhận thu đủ tiền mặt COD từ shipper và chính thức ghi nhận doanh thu theo nguyên tắc dồn tích (Accrual Basis)
     */
    public function confirmCodCollected(?string $note = null, ?int $actorId = null): void
    {
        $isCod = in_array((string)$this->payment_method, [1, '1', 'COD', 'cod', 'cash']) || empty($this->payment_method);
        if (!$isCod) {
            throw new \DomainException('Chỉ đơn hàng có hình thức thanh toán COD / tiền mặt mới thực hiện xác nhận thu COD.');
        }

        if ($this->delivery_status !== self::DELIVERY_DELIVERED) {
            throw new \DomainException('Chỉ có thể xác nhận thu tiền COD khi đơn hàng đã giao thành công.');
        }

        // Chống xác nhận trùng lặp nhiều lần (Idempotent)
        if ($this->payment_status === self::PAYMENT_PAID) {
            return;
        }

        $this->payment_status = self::PAYMENT_PAID;
        $this->paid_at = $this->paid_at ?: now();
        // Nguyên tắc kế toán dồn tích: Doanh thu được ghi nhận tại thời điểm giao hàng thực tế (delivered_at)
        $this->revenue_recognized_at = $this->delivered_at ?: now();
        $this->status = \App\Enums\OrderStatus::COMPLETED;
        if ($actorId) {
            $this->updated_by = $actorId;
        }

        $auditNote = 'Xác nhận đã thu đủ tiền COD' . ($note ? ": {$note}" : '');
        $this->delivery_note = ($this->delivery_note ? $this->delivery_note . ' | ' : '') . $auditNote;
        $this->save();

        // Ghi nhật ký kiểm toán giao nhận (Delivery Audit Log) - Lỗi sẽ nổi lên để DB::transaction rollback
        \App\Models\OrderDeliveryLog::create([
            'order_id' => $this->id,
            'user_id' => $actorId,
            'from_delivery_status' => self::DELIVERY_DELIVERED,
            'to_delivery_status' => self::DELIVERY_DELIVERED,
            'from_order_status' => (int)$this->status,
            'to_order_status' => (int)$this->status,
            'shipper_name' => $this->shipper_name,
            'shipper_phone' => $this->shipper_phone,
            'note' => $auditNote,
            'created_at' => now(),
        ]);

        $codRefCode = 'COD_' . $this->id . '_' . time();

        // Ghi nhật ký dòng tiền thanh toán (Payment Transaction Audit)
        \App\Models\PaymentTransaction::create([
            'order_id' => $this->id,
            'reference_code' => $codRefCode,
            'amount' => (int) $this->total_price,
            'content' => $auditNote,
            'gateway' => 'cod_cash',
            'status' => \App\Models\PaymentTransaction::STATUS_SUCCESS,
            'raw_payload' => json_encode([
                'actor_id' => $actorId,
                'delivered_at' => (string)$this->delivered_at,
                'confirmed_at' => (string)now(),
                'note' => $note,
            ]),
            'created_at' => now(),
        ]);

        // Báo dòng tiền thu COD cho Admin, Nhân viên và Khách hàng
        try {
            \App\Services\NotificationService::notifyPaymentSuccess($this, (float)$this->total_price, $codRefCode, 'Tiền mặt COD');
        } catch (\Exception $e) {}
    }

    /**
     * Tên và thông tin phương thức thanh toán
     */
    public function getPaymentMethodInfoAttribute(): array
    {
        return \App\Enums\PaymentMethod::getInfo($this->payment_method);
    }

    public function getPaymentMethodNameAttribute(): string
    {
        return $this->payment_method_info['name'];
    }

    /**
     * Tên hình thức phục vụ
     */
    public function getOrderStyleNameAttribute(): string
    {
        if ($this->table_id) {
            return 'Dùng bữa tại bàn';
        }
        if (trim($this->address ?? '') === 'Tại quán' || trim($this->name ?? '') === 'Khách POS') {
            return 'Tại quầy (POS)';
        }
        if ((int)$this->orderStyle === 3) {
            return 'Mang về';
        }
        return 'Giao hàng tận nơi';
    }

    /**
     * Tên khách hàng chuẩn xác của đơn hàng (ưu tiên name trên hóa đơn, sau đó là tài khoản khách hàng, loại trừ tài khoản admin/nhân viên)
     */
    public function getCustomerNameAttribute(): string
    {
        $name = trim($this->name ?? '');

        // Nếu là đơn dùng bữa tại bàn, tránh lặp lại tên bàn hoặc nhãn hệ thống
        if ($this->table_id) {
            if ($this->user && $this->user->roles === 'customer') {
                return $this->user->fullname ?: ($this->user->username ?: 'Khách hàng');
            }

            $lower = mb_strtolower($name);
            if (empty($name) || str_starts_with($lower, 'bàn') || str_contains($lower, 'khách gọi món') || $lower === 'khách tại bàn' || $lower === 'tại quán') {
                return 'Khách tại bàn';
            }

            return $name;
        }

        if (!empty($name)) {
            return $name;
        }

        if ($this->user && $this->user->roles === 'customer') {
            return $this->user->fullname ?: ($this->user->username ?: 'Khách hàng');
        }

        return 'Khách lẻ';
    }

    /**
     * Số điện thoại khách hàng chuẩn xác của đơn hàng
     */
    public function getCustomerPhoneAttribute(): string
    {
        if (!empty(trim($this->phone ?? ''))) {
            return trim($this->phone);
        }

        if ($this->user && $this->user->roles === 'customer' && !empty($this->user->phone)) {
            return $this->user->phone;
        }

        return '---';
    }

    public static array $validDeliveryTransitions = [
        self::DELIVERY_WAITING => [self::DELIVERY_WAITING, self::DELIVERY_PICKED_UP, self::DELIVERY_DELIVERING, self::DELIVERY_DELIVERED],
        self::DELIVERY_PICKED_UP => [self::DELIVERY_PICKED_UP, self::DELIVERY_DELIVERING, self::DELIVERY_DELIVERED, self::DELIVERY_FAILED],
        self::DELIVERY_DELIVERING => [self::DELIVERY_DELIVERING, self::DELIVERY_DELIVERED, self::DELIVERY_FAILED],
        self::DELIVERY_FAILED => [self::DELIVERY_FAILED, self::DELIVERY_WAITING],
        self::DELIVERY_DELIVERED => [self::DELIVERY_DELIVERED], // Idempotent no-op
    ];

    /**
     * Chuyen doi tien trinh giao hang va dong bo trang thai don hang tuong ung
     *
     * @throws \DomainException neu trang thai khong hop le hoac vi pham quy tac chuyen doi
     */
    public function applyDeliveryStatusTransition(string $deliveryStatus, ?string $note = null, ?bool $codCollected = null): void
    {
        // 1. Don hang da bi huy thi tuyet doi khong cho phep cap nhat giao hang
        if ((int)$this->status === \App\Enums\OrderStatus::CANCELLED) {
            throw new \DomainException('Đơn hàng đã bị hủy, không thể cập nhật tiến trình giao hàng.');
        }

        // 2. Kiem tra tinh idempotent khi da giao thanh cong
        if ($this->delivery_status === self::DELIVERY_DELIVERED) {
            if ($deliveryStatus === self::DELIVERY_DELIVERED) {
                if ($codCollected && $this->payment_status !== self::PAYMENT_PAID) {
                    $this->payment_status = self::PAYMENT_PAID;
                    $this->paid_at = $this->paid_at ?: now();
                    $this->revenue_recognized_at = $this->revenue_recognized_at ?: now();
                    $this->status = \App\Enums\OrderStatus::COMPLETED;
                    if ($note) {
                        $this->delivery_note = ($this->delivery_note ? $this->delivery_note . ' | ' : '') . $note;
                    }
                }
                return; // Da giao truoc do, khong lam gi ca (khong ghi de delivered_at)
            }
            throw new \DomainException('Đơn hàng đã giao thành công, không thể thay đổi hoặc chuyển ngược trạng thái.');
        }

        // 3. Kiem tra bang chuyen trang thai hop le (State Transition Whitelist)
        $currentStatus = $this->delivery_status ?: self::DELIVERY_WAITING;
        if (!isset(self::$validDeliveryTransitions[$currentStatus]) || !in_array($deliveryStatus, self::$validDeliveryTransitions[$currentStatus])) {
            throw new \DomainException("Không thể chuyển tiến trình giao hàng từ '{$currentStatus}' sang '{$deliveryStatus}'.");
        }

        // 3.5. Chính sách thanh toán trước đối với đơn giao hàng VietQR: Chưa thanh toán thì chưa được giao món/vận chuyển
        if (
            $this->isDelivery()
            && $this->isPrepaidOnlinePayment()
            && !$this->isPaid()
            && in_array($deliveryStatus, [self::DELIVERY_PICKED_UP, self::DELIVERY_DELIVERING, self::DELIVERY_DELIVERED], true)
        ) {
            throw new \DomainException('Đơn hàng chuyển khoản VietQR chưa hoàn tất thanh toán, chưa thể nhận hàng hoặc vận chuyển.');
        }

        // 4. Quy trinh xu ly giao hang that bai (failed)
        if ($deliveryStatus === self::DELIVERY_FAILED) {
            if (empty(trim($note ?? '')) && empty(trim($this->delivery_note ?? ''))) {
                throw new \DomainException('Vui lòng nhập lý do giao hàng thất bại vào phần ghi chú.');
            }
            $this->delivery_status = self::DELIVERY_FAILED;
            if ($note) {
                $this->delivery_note = $note;
            }
            $this->status = \App\Enums\OrderStatus::PROCESSING;
            return;
        }

        // 5. Quy trinh dieu phoi lai (tu failed ve waiting)
        if ($currentStatus === self::DELIVERY_FAILED && $deliveryStatus === self::DELIVERY_WAITING) {
            $this->delivery_status = self::DELIVERY_WAITING;
            $this->status = \App\Enums\OrderStatus::PROCESSING;
            if ($note) {
                $this->delivery_note = $note;
            }
            return;
        }

        $this->delivery_status = $deliveryStatus;
        if ($note) {
            $this->delivery_note = $note;
        }

        if ($deliveryStatus === self::DELIVERY_PICKED_UP || $deliveryStatus === self::DELIVERY_DELIVERING) {
            if (!$this->picked_up_at) {
                $this->picked_up_at = now();
            }
            if (in_array((int)$this->status, [\App\Enums\OrderStatus::PENDING, \App\Enums\OrderStatus::PROCESSING])) {
                $this->status = \App\Enums\OrderStatus::PROCESSING; // 1: Dang giao hang / Dang thuc hien
            }
        } elseif ($deliveryStatus === self::DELIVERY_DELIVERED) {
            if (!$this->delivered_at) {
                $this->delivered_at = now();
            }

            // Giao thanh cong chuyen status don sang COMPLETED (hoan tat giao nhan)
            $this->status = \App\Enums\OrderStatus::COMPLETED;

            $isCod = in_array((string)$this->payment_method, [1, '1', 'COD', 'cod', 'cash']) 
                || empty($this->payment_method);

            // Chỉ chấp nhận COD là đã thanh toán khi có xác nhận tường minh codCollected === true (không dựa vào chuỗi ghi chú)
            $isConfirmedCod = ($codCollected === true);

            if ($isCod) {
                // Với đơn COD: Chỉ đánh dấu đã thanh toán và ghi nhận doanh thu khi ĐÃ XÁC NHẬN thu tiền mặt
                if ($isConfirmedCod) {
                    $this->payment_status = self::PAYMENT_PAID;
                    $this->paid_at = $this->paid_at ?: now();
                    $this->revenue_recognized_at = $this->revenue_recognized_at ?: now();
                } else {
                    // Chưa xác nhận thu tiền COD: Giữ payment_status = pending, không ghi nhận doanh thu
                    if ($this->payment_status !== self::PAYMENT_PAID) {
                        $this->payment_status = self::PAYMENT_PENDING;
                    }
                }
            } else {
                // Đơn đã thanh toán trực tuyến từ trước (VietQR): Giao thành công ghi nhận doanh thu
                if ($this->payment_status === self::PAYMENT_PAID) {
                    $this->revenue_recognized_at = $this->revenue_recognized_at ?: now();
                }
            }
        }
    }
}
