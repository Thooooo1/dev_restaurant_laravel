<?php

namespace App\Http\Controllers\frontend;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Product;
use App\Models\Category;
use App\Models\Brand;
use App\Models\Post;
use App\Models\Review;
use App\Services\ProductContentFormatter;

class ProductController extends Controller
{
    public function index()
    {
        return view("frontend.product_gridview");
    }
    public function product_gridview()
    {
        return view("frontend.product_gridview");
    }

    public function product_detail($slug)
    {

        $product = Product::with(['brand', 'category'])->where('slug', $slug)->firstOrFail();
        $reviews = Review::with(['product', 'user'])
            ->where('product_id', $product->id)
            ->orderBy('created_at', 'DESC')
            ->get();

        $relatedProducts = Product::where('category_id', $product->category_id)
            ->where('id', '!=', $product->id)
            ->limit(5)
            ->get();

        $relatedBrandProducts = Product::where('brand_id', $product->brand_id)
            ->where('id', '!=', $product->id)
            ->limit(4)
            ->get();

        $blogQuery = Post::where('status', 1);
        if (\Illuminate\Support\Facades\Schema::hasColumn('post', 'new')) {
            $blogQuery->where('new', 1);
        }
        $blogs = $blogQuery->orderBy('created_at', 'desc')->limit(3)->get();
        $formattedContent = app(ProductContentFormatter::class)->format($product->content, $product->name);

        return view("frontend.product-detail", compact('product', 'relatedProducts', 'relatedBrandProducts', 'blogs', 'reviews', 'formattedContent'));
    }

    public function quickSearch(Request $request)
    {
        $q = trim((string) $request->input('q', ''));
        if (empty($q)) {
            return response()->json([
                'total' => 0,
                'items' => [],
            ]);
        }

        // Tối ưu truy vấn SQL trực tiếp thay vì nạp toàn bộ sản phẩm vào bộ nhớ
        $tablePrefix = \Illuminate\Support\Facades\DB::connection()->getTablePrefix();
        $fullProductTable = $tablePrefix . (new Product)->getTable();
        $slugQ = \Illuminate\Support\Str::slug($q);

        $products = Product::where('product.status', 1)
            ->join('category', 'product.category_id', '=', 'category.id')
            ->where('category.status', 1)
            ->where(function ($query) use ($q, $slugQ) {
                $query->where('product.name', 'like', "%{$q}%")
                      ->orWhere('category.name', 'like', "%{$q}%");
                if (!empty($slugQ)) {
                    $query->orWhere('product.slug', 'like', "%{$slugQ}%");
                }
            })
            ->select('product.*', 'category.name as category_name')
            ->orderByRaw("CASE WHEN {$fullProductTable}.name LIKE ? THEN 1 WHEN {$fullProductTable}.name LIKE ? THEN 2 ELSE 3 END", ["{$q}%", "%{$q}%"])
            ->take(15)
            ->get();

        $items = $products->map(function ($item) {
            $hasDiscount = !empty($item->price_sale) && !empty($item->price_buy) && ($item->price_sale < $item->price_buy);
            $effectivePrice = $item->price_sale > 0 ? $item->price_sale : $item->price_buy;
            $imgSrc = !empty($item->image) && file_exists(public_path('images/product/' . $item->image))
                ? asset('images/product/' . $item->image)
                : asset('images/default-product.png');

            return [
                'id' => $item->id,
                'name' => $item->name,
                'slug' => $item->slug,
                'category_name' => $item->category_name,
                'price_formatted' => number_format($effectivePrice, 0, ',', '.') . '₫',
                'old_price_formatted' => $hasDiscount ? number_format($item->price_buy, 0, ',', '.') . '₫' : null,
                'has_discount' => $hasDiscount,
                'image' => $imgSrc,
                'url' => route('site.product.detail', ['slug' => $item->slug]),
            ];
        });

        return response()->json([
            'total' => $items->count(),
            'items' => $items,
        ]);
    }
}
