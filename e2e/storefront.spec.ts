import { test, expect } from '@playwright/test';

test('homepage is Arabic RTL and exposes primary navigation', async ({ page }) => {
    await page.goto('/');
    await expect(page.locator('html')).toHaveAttribute('dir', 'rtl');
    await expect(page.getByRole('heading', { name: /مستلزمات أعمالك، في مكان واحد/ })).toBeVisible();
    await expect(page.getByRole('link', { name: 'المنتجات' }).first()).toBeVisible();
});

test('product catalog route loads with search and filters', async ({ page }) => {
    await page.goto('/products');
    await expect(page.getByRole('heading', { name: 'جميع المنتجات' })).toBeVisible();
    await expect(page.getByPlaceholder('اسم المنتج أو رمزه...')).toBeVisible();
});

test('catalog search submits server-side filters', async ({ page }) => {
    await page.goto('/products?q=nonexistent-product-xyz');
    await expect(page.getByRole('heading', { name: 'لا توجد منتجات مطابقة' })).toBeVisible();
});

test('unknown product pages are not visible to visitors', async ({ page }) => {
    // Environment-independent slug: draft visibility itself is covered by
    // the Pest suite with seeded drafts.
    const response = await page.goto('/products/nonexistent-product-xyz-404');
    expect(response?.status()).toBe(404);
});

test('admin login page loads, redirects guests, and authenticates with CI fixture', async ({ page }) => {
    const assetFailures: string[] = [];
    const runtimeErrors: string[] = [];
    page.on('response', (response) => {
        if (/\/(js|css|fonts)\/filament\//.test(response.url()) && response.status() >= 400) {
            assetFailures.push(`${response.status()} ${response.url()}`);
        }
    });
    page.on('pageerror', (error) => runtimeErrors.push(error.message));

    await page.goto('/admin/login');
    await expect(page.getByRole('heading', { name: 'الدخول إلى حسابك' })).toBeVisible();
    await expect(page.getByRole('textbox', { name: /البريد الإلكتروني/ })).toBeVisible();
    await expect(page.getByRole('textbox', { name: /كلمة المرور/ })).toBeVisible();
    const submit = page.getByRole('button', { name: 'تسجيل الدخول', exact: true });
    await expect(submit).toBeVisible();
    await expect(submit).toBeEnabled();

    await page.goto('/admin');
    await expect(page).toHaveURL(/\/admin\/login/);

    const email = process.env.E2E_ADMIN_EMAIL;
    const password = process.env.E2E_ADMIN_PASSWORD;
    if (process.env.CI || email || password) {
        expect(email, 'isolated CI login email must be configured').toBeTruthy();
        expect(password, 'isolated CI login password must be configured').toBeTruthy();
        await page.getByRole('textbox', { name: /البريد الإلكتروني/ }).fill(email!);
        await page.getByRole('textbox', { name: /كلمة المرور/ }).fill(password!);
        await submit.click();
        await expect(page).toHaveURL(/\/admin\/?$/);
        await expect(page.getByText('منتجات المؤسسة', { exact: true })).toBeVisible({ timeout: 15_000 });
    }

    expect(assetFailures, 'Filament assets must load successfully').toEqual([]);
    expect(runtimeErrors, 'admin panel must not produce uncaught JavaScript errors').toEqual([]);
});

test('storefront is usable on a mobile viewport', async ({ page }) => {
    await page.setViewportSize({ width: 360, height: 740 });
    await page.goto('/');
    await expect(page.locator('html')).toHaveAttribute('dir', 'rtl');
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1);
    expect(overflow).toBeTruthy();

    await page.goto('/products');
    await expect(page.getByRole('heading', { name: 'جميع المنتجات' })).toBeVisible();
});

test('guest order tracking page loads without an account', async ({ page }) => {
    await page.goto('/orders/track');
    await expect(page.getByRole('heading', { name: 'تتبع طلبك' })).toBeVisible();
    // The recovery form below repeats the reference label; scope to the
    // primary tracking form (first form on the page).
    const trackForm = page.locator('form.commerce-form').first();
    await expect(trackForm.getByLabel(/مرجع الطلب/)).toBeVisible();
    await expect(trackForm.getByLabel(/رمز التتبع/)).toBeVisible();
    await expect(page.getByRole('heading', { name: 'فقدت رمز التتبع؟' })).toBeVisible();
});

// Full purchase flow runs only against an isolated test environment where
// sales are enabled with e2e fixture data (seeded by the guarded
// `php artisan shmri:e2e-seed` command into a throwaway test/e2e database;
// the default operating mode stays inquiry):
//   E2E_SALES=1 E2E_PRODUCT_SLUG=<e2e-fixed-price-slug> npm run test:e2e
// Fixture: price 25.00, min order quantity 2, order multiple 2.
test('guest can buy with bank transfer and track the order (dev sales only)', async ({ page }) => {
    test.skip(!process.env.E2E_SALES, 'requires dev sales mode + isolated e2e data');
    const slug = process.env.E2E_PRODUCT_SLUG || 'e2e-fixed-price';

    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto(`/products/${slug}`);
    // Minimum valid quantity (2, by multiples of 2) is prefilled.
    await expect(page.getByLabel('الكمية', { exact: true })).toHaveValue('2');
    await page.getByRole('button', { name: 'أضف إلى السلة' }).click();
    await expect(page.getByText('أُضيف المنتج إلى السلة.')).toBeVisible();
    await page.getByRole('button', { name: 'فتح القائمة' }).click();
    await page.getByRole('navigation', { name: 'قائمة الجوال' }).getByRole('link', { name: /سلة التسوق/ }).click();
    await expect(page.getByRole('heading', { name: 'سلة التسوق' })).toBeVisible();
    await expect(page.getByText('50.00 ر.س').first()).toBeVisible();

    // Quantity steps respect the order multiple: 2 -> 4, subtotal 100.00.
    await page.getByRole('button', { name: 'زيادة' }).click();
    await expect(page.getByLabel('الكمية')).toHaveValue('4');
    await expect(page.getByText('100.00 ر.س').first()).toBeVisible();
    // Stepping down returns to the minimum and then cannot go below it.
    await page.getByRole('button', { name: 'إنقاص' }).click();
    await expect(page.getByLabel('الكمية')).toHaveValue('2');
    await expect(page.getByRole('button', { name: 'إنقاص' })).toBeDisabled();
    // Manual entry snaps up to a valid multiple instead of failing silently:
    // typing 3 (multiple is 2) becomes 4 and the server subtotal follows.
    await page.getByLabel('الكمية').fill('3');
    await page.getByLabel('الكمية').press('Tab');
    await expect(page.getByLabel('الكمية')).toHaveValue('4');
    await expect(page.getByText('100.00 ر.س').first()).toBeVisible();

    await page.getByRole('link', { name: 'إتمام الشراء كضيف' }).click();
    await expect(page.getByRole('heading', { name: 'إتمام الشراء كضيف' })).toBeVisible();
    await expect(page.getByText('100.00 ر.س').first()).toBeVisible();

    await page.getByLabel(/الاسم الكامل/).fill('عميل المؤسسة');
    await page.getByLabel(/رقم الجوال/).fill('0501234567');
    await page.getByLabel(/استلام من المتجر/).check();
    // No electronic payment is offered until a real provider is approved:
    // only cash on delivery and bank transfer appear at checkout.
    await expect(page.getByLabel(/الدفع الإلكتروني/)).toHaveCount(0);
    await expect(page.getByLabel(/الدفع عند الاستلام/)).toBeVisible();
    await page.getByLabel(/تحويل بنكي/).check();
    await page.getByLabel(/أوافق على سياسات/).check();
    await page.getByRole('button', { name: 'تأكيد الطلب' }).click();

    // Order page: capture the one-time tracking token and reference.
    await expect(page.getByText(/رمز تتبع طلبك/)).toBeVisible({ timeout: 15_000 });
    await expect(page.getByText('بانتظار التحويل').first()).toBeVisible();
    const token = (await page.locator('.commerce-token code').innerText()).trim();
    expect(token.length).toBeGreaterThanOrEqual(32);
    const orderReference = (await page.locator('bdi[dir="ltr"]').first().innerText()).trim();
    expect(orderReference).not.toBe('');

    // Guest tracking in a fresh navigation: reference + token, no account.
    await page.goto('/orders/track');
    const trackForm = page.locator('form.commerce-form').first();
    await trackForm.getByLabel(/مرجع الطلب/).fill(orderReference);
    await trackForm.getByLabel(/رمز التتبع/).fill(token);
    await page.getByRole('button', { name: 'عرض الطلب' }).click();
    await expect(page.getByRole('heading', { name: new RegExp(orderReference) })).toBeVisible();
    await expect(page.getByText('بانتظار التحويل').first()).toBeVisible();
});

test('guest can order with delivery and cash on delivery (dev sales only)', async ({ page }) => {
    test.skip(!process.env.E2E_SALES, 'requires dev sales mode + isolated e2e data');
    const slug = process.env.E2E_PRODUCT_SLUG || 'e2e-fixed-price';

    await page.goto(`/products/${slug}`);
    await page.getByRole('button', { name: 'أضف إلى السلة' }).click();
    await expect(page.getByText('أُضيف المنتج إلى السلة.')).toBeVisible();
    await page.goto('/checkout');
    await expect(page.getByRole('heading', { name: 'إتمام الشراء كضيف' })).toBeVisible();

    await page.getByLabel(/الاسم الكامل/).fill('عميل المؤسسة');
    await page.getByLabel(/رقم الجوال/).fill('0501234567');
    await page.getByLabel('توصيل', { exact: true }).check();
    // Server quote: subtotal 50.00 + delivery zone fee 15.00 = 65.00.
    await page.getByLabel(/داخل المدينة/).check();
    await page.getByLabel(/العنوان/).fill('حي النرجس، شارع الأمير محمد');
    await expect(page.getByText('65.00 ر.س')).toBeVisible();
    await page.getByLabel(/الدفع عند الاستلام/).check();
    await page.getByLabel(/أوافق على سياسات/).check();
    await page.getByRole('button', { name: 'تأكيد الطلب' }).click();

    await expect(page.getByText(/رمز تتبع طلبك/)).toBeVisible({ timeout: 15_000 });
    await expect(page.getByText('65.00 ر.س').first()).toBeVisible();
});

test('other delivery area shows coming soon and blocks delivery completion (dev sales only)', async ({ page }) => {
    test.skip(!process.env.E2E_SALES, 'requires dev sales mode + isolated e2e data');
    const slug = process.env.E2E_PRODUCT_SLUG || 'e2e-fixed-price';

    await page.goto(`/products/${slug}`);
    await page.getByRole('button', { name: 'أضف إلى السلة' }).click();
    await expect(page.getByText('أُضيف المنتج إلى السلة.')).toBeVisible();
    await page.goto('/checkout');
    await expect(page.getByRole('heading', { name: 'إتمام الشراء كضيف' })).toBeVisible();

    await page.getByLabel('توصيل', { exact: true }).check();
    await page.getByLabel(/منطقة أخرى/).check();
    await expect(page.getByText(/التوصيل إلى منطقتك قريباً ستكون متاحة/)).toBeVisible();
    await expect(page.getByRole('button', { name: 'تأكيد الطلب' })).toBeDisabled();

    // Pickup remains available as the alternative.
    await page.getByLabel(/استلام من المتجر/).check();
    await expect(page.getByText(/التوصيل إلى منطقتك قريباً ستكون متاحة/)).toBeHidden();

    // Delivery-areas page lists announced areas + coming-soon wording.
    await page.goto('/delivery-areas');
    await expect(page.getByRole('heading', { name: 'مناطق التوصيل', exact: true })).toBeVisible();
    await expect(page.getByText(/قريباً ستكون متاحة/).first()).toBeVisible();
});

test('guest chooses wholesale sale unit and buys a carton (dev sales only)', async ({ page }) => {
    test.skip(!process.env.E2E_SALES, 'requires dev sales mode + isolated e2e data');

    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto('/products/e2e-sale-units');
    // Both approved units are offered with price and contents.
    await expect(page.getByText('اختر وحدة البيع')).toBeVisible();
    await expect(page.getByText('يحتوي: 20 ربطة')).toBeVisible();
    await page.getByLabel(/كرتون/).check();
    await expect(page.getByText('110.00').first()).toBeVisible();
    await page.getByRole('button', { name: 'أضف إلى السلة' }).first().click();
    await expect(page.getByText('أُضيف المنتج إلى السلة.')).toBeVisible();

    await page.goto('/cart');
    await expect(page.getByRole('heading', { name: 'سلة التسوق' })).toBeVisible();
    await expect(page.locator('.commerce-totals')).toContainText('110.00 ر.س');
    // The cart shows the chosen unit and can switch back to retail.
    await expect(page.getByLabel('وحدة البيع')).toBeVisible();
});
