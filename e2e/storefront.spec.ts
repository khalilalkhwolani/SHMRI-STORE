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
