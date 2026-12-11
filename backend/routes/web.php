<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\{HomeController,LanguageController,ShopController,CartController,OrderController,PaymentController,AssistantController,ComplaintController,ProfileController,EmailVerificationController,PasswordResetController,AccountLockController,StripeCheckoutController};
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Admin\{AdminAuthController,AdminDashboardController,AdminOrderController,AdminProductController,AdminCategoryController,AdminBannerController,AdminPaymentController,AdminComplaintController,AdminAccountController,AdminMailController,AdminReportController,AdminCouponController};
Route::get('/',[HomeController::class,'index'])->name('home');
Route::get('/language/{locale}',[LanguageController::class,'switch'])->whereIn('locale',['en','ar'])->name('language.switch');
Route::get('/shop/{category?}',[ShopController::class,'index'])->name('shop');
// Old /menu URLs (from before the store was renamed) keep working: permanent redirect to the new address.
Route::get('/menu/item/{product}',fn(string $product)=>redirect()->route('shop.item',['product'=>$product],301))->whereNumber('product');
Route::get('/menu/{category?}',fn(?string $category=null)=>redirect()->to(route('shop',array_filter([$category]),false).(request()->getQueryString()?'?'.request()->getQueryString():''),301));
Route::get('/product/{product}',[ShopController::class,'show'])->whereNumber('product')->name('shop.item');
Route::get('/cart',[CartController::class,'index'])->name('cart');
Route::post('/cart/items',[CartController::class,'add'])->name('cart.add');
Route::patch('/cart/items/{line}',[CartController::class,'update'])->where('line','[0-9]+(?:-[0-9]+|-c-[a-f0-9]{64})?')->name('cart.update');
Route::delete('/cart/items/{line}',[CartController::class,'remove'])->where('line','[0-9]+(?:-[0-9]+|-c-[a-f0-9]{64})?')->name('cart.remove');
Route::post('/cart/coupon',[CartController::class,'applyCoupon'])->middleware('throttle:20,1')->name('cart.coupon.apply');
Route::delete('/cart/coupon',[CartController::class,'removeCoupon'])->name('cart.coupon.remove');
Route::view('/about','about')->name('about');
Route::view('/contact','contact')->name('contact');
Route::view('/privacy','legal.privacy')->name('privacy');
Route::view('/terms','legal.terms')->name('terms');
Route::get('/robots.txt',[App\Http\Controllers\SeoController::class,'robots'])->name('robots');
Route::get('/sitemap.xml',[App\Http\Controllers\SeoController::class,'sitemap'])->name('sitemap');
Route::post('/assistant/message',[AssistantController::class,'reply'])->middleware('throttle:assistant')->name('assistant.reply');
Route::middleware('guest')->group(function(){Route::get('/login',[AuthController::class,'loginForm'])->name('login');Route::post('/login',[AuthController::class,'login'])->middleware('throttle:login')->name('login.store');Route::get('/register',[AuthController::class,'registerForm'])->name('register');Route::post('/register',[AuthController::class,'register'])->middleware('throttle:register')->middleware('human')->name('register.store');
});
Route::get('/verify-email',[EmailVerificationController::class,'show'])->name('verify.show');
Route::post('/verify-email',[EmailVerificationController::class,'verify'])->middleware('throttle:10,1')->name('verify.store');
Route::post('/verify-email/resend',[EmailVerificationController::class,'resend'])->middleware('throttle:3,10')->name('verify.resend');
Route::middleware('guest')->group(function(){Route::get('/forgot-password',[PasswordResetController::class,'requestForm'])->name('password.request');Route::post('/forgot-password',[PasswordResetController::class,'sendCode'])->middleware('throttle:5,10')->name('password.email');Route::get('/reset-password',[PasswordResetController::class,'resetForm'])->name('password.reset.form');Route::post('/reset-password',[PasswordResetController::class,'reset'])->middleware('throttle:10,10')->name('password.update.store');});
Route::get('/account/lock',[AccountLockController::class,'show'])->middleware('signed')->name('account.lock');
Route::post('/account/lock',[AccountLockController::class,'lock'])->middleware(['signed','throttle:10,10'])->name('account.lock.store');
Route::post('/logout',[AuthController::class,'logout'])->middleware('auth')->name('logout');
Route::middleware(['auth','auth.session'])->group(function(){
 Route::get('/checkout',[OrderController::class,'checkout'])->name('checkout');Route::post('/orders',[OrderController::class,'store'])->middleware('throttle:10,1')->name('orders.store');Route::get('/orders/{order}',[OrderController::class,'show'])->name('orders.show');
 Route::post('/orders/{order}/pay',[PaymentController::class,'start'])->middleware('throttle:20,1')->name('orders.pay');
 Route::post('/orders/{order}/pay-stripe',[StripeCheckoutController::class,'start'])->middleware('throttle:20,1')->name('orders.stripe.pay');
 Route::get('/profile',[ProfileController::class,'show'])->name('profile.show');Route::patch('/profile',[ProfileController::class,'update'])->middleware('throttle:6,1')->name('profile.update');Route::post('/profile/email/verify',[ProfileController::class,'verifyEmail'])->middleware('throttle:6,1')->name('profile.email.verify');Route::delete('/profile',[ProfileController::class,'destroy'])->name('profile.destroy');Route::get('/profile/orders',[ProfileController::class,'orders'])->name('profile.orders');
 Route::get('/complaints',[ComplaintController::class,'index'])->name('complaints.index');Route::post('/complaints',[ComplaintController::class,'store'])->middleware(['throttle:5,10','human'])->name('complaints.store');
});

// ---------------------------------------------------------------------------
// Admin panel (Arabic / RTL). Own login page; every other route needs a staff
// account plus a specific permission (see config/vero.php).
// ---------------------------------------------------------------------------
Route::prefix('admin')->name('admin.')->middleware(['admin.ip', 'admin.locale'])->group(function () {
    Route::get('/login', [AdminAuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AdminAuthController::class, 'login'])->middleware('throttle:admin-login')->name('login.store');
    Route::get('/login/verify', [AdminAuthController::class, 'showVerify'])->name('login.verify');
    Route::post('/login/verify', [AdminAuthController::class, 'verify'])->middleware('throttle:admin-code')->name('login.verify.store');
    Route::post('/login/verify/resend', [AdminAuthController::class, 'resend'])->middleware('throttle:3,10')->name('login.verify.resend');


    Route::middleware(['auth', 'auth.session', 'admin'])->group(function () {
        Route::post('/logout', [AdminAuthController::class, 'logout'])->name('logout');
        Route::get('/', [AdminDashboardController::class, 'index'])->middleware('permission:orders.view')->name('dashboard');

        // Password (any staff member can change their own)
        Route::get('/password', [AdminAccountController::class, 'edit'])->name('password.edit');
        Route::put('/password', [AdminAccountController::class, 'update'])->middleware('throttle:6,1')->name('password.update');

        // Orders
        Route::middleware('permission:orders.view')->group(function () {
            Route::get('/orders', [AdminOrderController::class, 'index'])->name('orders.index');
            Route::get('/orders/{order}', [AdminOrderController::class, 'show'])->whereNumber('order')->name('orders.show');
        });
        Route::patch('/orders/{order}/status', [AdminOrderController::class, 'update'])->middleware('permission:orders.update')->name('orders.status');
        Route::get('/orders/{order}/receipt', [AdminOrderController::class, 'receipt'])->middleware('permission:receipts.view')->name('orders.receipt');

        // Products
        Route::middleware('permission:products.manage')->prefix('products')->name('products.')->group(function () {
            Route::get('/', [AdminProductController::class, 'index'])->name('index');
            Route::get('/create', [AdminProductController::class, 'create'])->name('create');
            Route::post('/', [AdminProductController::class, 'store'])->name('store');
            Route::get('/{product}/edit', [AdminProductController::class, 'edit'])->name('edit');
            Route::put('/{product}', [AdminProductController::class, 'update'])->name('update');
            Route::patch('/{product}/flags', [AdminProductController::class, 'flags'])->name('flags');
            Route::delete('/{product}', [AdminProductController::class, 'destroy'])->name('destroy');
        });

        // Categories
        Route::middleware('permission:categories.manage')->prefix('categories')->name('categories.')->group(function () {
            Route::get('/', [AdminCategoryController::class, 'index'])->name('index');
            Route::post('/', [AdminCategoryController::class, 'store'])->name('store');
            Route::put('/{category}', [AdminCategoryController::class, 'update'])->name('update');
            Route::delete('/{category}', [AdminCategoryController::class, 'destroy'])->name('destroy');
        });

        // Banners
        Route::middleware('permission:banners.manage')->prefix('banners')->name('banners.')->group(function () {
            Route::get('/', [AdminBannerController::class, 'index'])->name('index');
            Route::get('/create', [AdminBannerController::class, 'create'])->name('create');
            Route::post('/', [AdminBannerController::class, 'store'])->name('store');
            Route::get('/{banner}/edit', [AdminBannerController::class, 'edit'])->name('edit');
            Route::put('/{banner}', [AdminBannerController::class, 'update'])->name('update');
            Route::patch('/{banner}/toggle', [AdminBannerController::class, 'toggle'])->name('toggle');
            Route::delete('/{banner}', [AdminBannerController::class, 'destroy'])->name('destroy');
        });

        // Payment settings (admin only)
        Route::get('/payments', [AdminPaymentController::class, 'edit'])->middleware('permission:payments.settings')->name('payments.edit');
        Route::put('/payments', [AdminPaymentController::class, 'update'])->middleware('permission:payments.settings')->name('payments.update');

        // Complaints
        Route::middleware('permission:complaints.manage')->prefix('complaints')->name('complaints.')->group(function () {
            Route::get('/', [AdminComplaintController::class, 'index'])->name('index');
            Route::get('/{complaint}', [AdminComplaintController::class, 'show'])->name('show');
            Route::put('/{complaint}', [AdminComplaintController::class, 'update'])->name('update');
        });

        // Email settings (admin only: the permission is not in any role list, so only the '*' admin role has it)
        Route::middleware('permission:mail.settings')->prefix('mail')->name('mail.')->group(function () {
            Route::get('/', [AdminMailController::class, 'edit'])->name('edit');
            Route::put('/', [AdminMailController::class, 'update'])->name('update');
            Route::post('/test', [AdminMailController::class, 'test'])->middleware('throttle:5,10')->name('test');
        });

        Route::middleware('permission:reports.view')->prefix('reports')->name('reports.')->group(function () {
            Route::get('/', [AdminReportController::class, 'index'])->name('index');
            Route::get('/export', [AdminReportController::class, 'export'])->name('export');
        });

        Route::middleware('permission:coupons.manage')->prefix('coupons')->name('coupons.')->group(function () {
            Route::get('/', [AdminCouponController::class, 'index'])->name('index');
            Route::post('/', [AdminCouponController::class, 'store'])->name('store');
            Route::patch('/{coupon}/toggle', [AdminCouponController::class, 'toggle'])->name('toggle');
        });

        Route::get('/activity', [AdminDashboardController::class, 'activity'])->middleware('permission:activity.view')->name('activity');
    });
});
