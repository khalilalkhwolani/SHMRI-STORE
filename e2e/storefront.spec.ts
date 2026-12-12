import { test, expect } from '@playwright/test';

test('homepage is Arabic RTL and exposes primary navigation', async ({ page }) => {
    await page.goto('/');
    await expect(page.locator('html')).toHaveAttribute('dir', 'rtl');
    await expect(page.getByRole('heading', { name: /كل ما تحتاجه للتغليف/ })).toBeVisible();
    await expect(page.getByRole('link', { name: 'المنتجات' }).first()).toBeVisible();
});

test('product catalog route loads with search and filters', async ({ page }) => {
    await page.goto('/products');
    await expect(page.getByRole('heading', { name: 'جميع المنتجات' })).toBeVisible();
    await expect(page.getByPlaceholder('اسم المنتج أو رمز SKU')).toBeVisible();
});

test('catalog search submits server-side filters', async ({ page }) => {
    await page.goto('/products?q=nonexistent-product-xyz');
    await expect(page.getByRole('heading', { name: 'لا توجد منتجات مطابقة' })).toBeVisible();
});

test('unknown and draft product pages are not visible to visitors', async ({ page }) => {
    const response = await page.goto('/products/draft-paper-cups-7oz');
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
        await expect(page.getByText('إجمالي المنتجات', { exact: true })).toBeVisible();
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
    await expect(page.getByLabel(/مرجع الطلب/)).toBeVisible();
    await expect(page.getByLabel(/رمز التتبع/)).toBeVisible();
});

// Full purchase flow runs only against an isolated test environment where
// sales + fake payment are enabled with labelled e2e data (CI seeds it in a
// throwaway database; the default operating mode stays inquiry):
//   E2E_SALES=1 E2E_PRODUCT_SLUG=<e2e-fixed-price-slug> npm run test:e2e
test('guest can buy with fake payment and track the order (dev sales only)', async ({ page }) => {
    test.skip(!process.env.E2E_SALES, 'requires dev sales mode + isolated e2e data');
    const slug = process.env.E2E_PRODUCT_SLUG || 'e2e-fixed-price';

    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto(`/products/${slug}`);
    await page.getByRole('button', { name: 'أضف إلى السلة' }).click();
    await expect(page.getByRole('heading', { name: 'سلة التسوق' })).toBeVisible();
    await page.getByRole('link', { name: 'إتمام الشراء كضيف' }).click();
    await expect(page.getByRole('heading', { name: 'إتمام الشراء كضيف' })).toBeVisible();

    await page.getByLabel(/الاسم الكامل/).fill('عميل المؤسسة');
    await page.getByLabel(/رقم الجوال/).fill('0501234567');
    await page.getByLabel(/استلام من المتجر/).check();
    await page.getByLabel(/الدفع الإلكتروني/).check();
    await page.getByLabel(/أوافق على سياسات/).check();
    await page.getByRole('button', { name: 'تأكيد الطلب' }).click();

    // Fake payment page (development/testing only). Capture the one-time
    // tracking token and the order reference before paying.
    await expect(page.getByRole('heading', { name: /إتمام الدفع/ })).toBeVisible();
    const token = (await page.locator('.commerce-token code').innerText()).trim();
    expect(token.length).toBeGreaterThanOrEqual(32);
    const orderReference = (await page.locator('bdi[dir="ltr"]').first().innerText()).trim();
    expect(orderReference).not.toBe('');

    await page.getByRole('button', { name: 'ادفع الآن' }).click();
    await expect(page.getByText(/رمز تتبع طلبك/)).toBeVisible();
    await expect(page.getByText('مدفوع', { exact: true })).toBeVisible();

    // Guest tracking in a fresh navigation: reference + token, no account.
    await page.goto('/orders/track');
    await page.getByLabel(/مرجع الطلب/).fill(orderReference);
    await page.getByLabel(/رمز التتبع/).fill(token);
    await page.getByRole('button', { name: 'عرض الطلب' }).click();
    await expect(page.getByRole('heading', { name: new RegExp(orderReference) })).toBeVisible();
    await expect(page.getByText('مدفوع', { exact: true })).toBeVisible();
});
