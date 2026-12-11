import { test, expect } from '@playwright/test';

test('homepage is Arabic RTL and exposes primary navigation', async ({ page }) => {
    await page.goto('/');
    await expect(page.locator('html')).toHaveAttribute('dir', 'rtl');
    await expect(page.getByRole('heading', { name: /كل ما تحتاجه للتغليف/ })).toBeVisible();
    await expect(page.getByRole('link', { name: 'المنتجات' }).first()).toBeVisible();
});

test('product catalog route loads', async ({ page }) => {
    await page.goto('/products');
    await expect(page.getByRole('heading', { name: 'جميع المنتجات' })).toBeVisible();
});
