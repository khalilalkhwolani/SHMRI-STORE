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

test('admin login page loads and admin redirects guests', async ({ page }) => {
    await page.goto('/admin/login');
    await expect(page.getByText('تسجيل الدخول').first()).toBeVisible();

    await page.goto('/admin');
    await expect(page).toHaveURL(/\/admin\/login/);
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

// Full purchase flow runs only against a development environment where
// sales + fake payment are enabled with labelled demo data:
//   E2E_SALES=1 E2E_PRODUCT_SLUG=<demo-fixed-price-slug> npm run test:e2e
test('guest can buy with fake payment and track the order (dev sales only)', async ({ page }) => {
    test.skip(!process.env.E2E_SALES, 'requires dev sales mode + demo data');
    const slug = process.env.E2E_PRODUCT_SLUG || 'demo-fixed-price';

    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto(`/products/${slug}`);
    await page.getByRole('button', { name: 'أضف إلى السلة' }).click();
    await expect(page.getByRole('heading', { name: 'سلة التسوق' })).toBeVisible();
    await page.getByRole('link', { name: 'إتمام الشراء كضيف' }).click();
    await expect(page.getByRole('heading', { name: 'إتمام الشراء كضيف' })).toBeVisible();

    await page.getByLabel(/الاسم الكامل/).fill('عميل تجريبي');
    await page.getByLabel(/رقم الجوال/).fill('0501234567');
    await page.getByLabel(/أوافق على سياسات/).check();
    await page.getByRole('button', { name: 'تأكيد الطلب' }).click();

    // Fake payment page (development only), then order confirmation.
    await expect(page.getByRole('heading', { name: /دفع تجريبي/ })).toBeVisible();
    await page.getByRole('button', { name: 'محاكاة دفع ناجح' }).click();
    await expect(page.getByText(/رمز تتبع طلبك/)).toBeVisible();
    await expect(page.getByText('مدفوع')).toBeVisible();
});
