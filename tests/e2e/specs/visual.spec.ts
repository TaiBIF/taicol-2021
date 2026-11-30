import { test, expect, waitForApi } from '../helpers/fixtures';
import { env, userState } from '../helpers/env';
import type { Locator, Page } from '@playwright/test';

/**
 * 主要頁面截圖比對：在舊版測試站產生 baseline（--update-snapshots）並 commit，
 * F2（Vite）、F3（Vue 3）後用同一份 baseline 檢查樣式有沒有跑掉。
 * 只截固定內容的頁面；列表的資料列與筆數會隨 DB 變動（其他 spec 也會同時新增 E2E- 資料），一律遮住。
 * baseline 存在 specs/visual.spec.ts-snapshots/，一律在 Playwright Docker image 內產生與比對。
 */

const kwQuery = encodeURIComponent(`text: ${env.keyword}`);

const shot = (page: Page, name: string, opts: { mask?: Locator[]; fullPage?: boolean } = {}) =>
    expect(page).toHaveScreenshot(`${name}.png`, {
        fullPage: opts.fullPage ?? false,
        mask: opts.mask ?? [],
        animations: 'disabled',
        caret: 'hide',
        // 文字反鋸齒等細微差異容許 1%；版面或樣式跑掉會遠超過
        maxDiffPixelRatio: 0.01,
    });

/** 列表頁：等搜尋 API，遮住資料列與筆數 */
async function listShot(page: Page, name: string, url: string, api: string) {
    const res = waitForApi(page, api);
    await page.goto(url);
    expect((await res).status()).toBe(200);
    await expect(page.locator('.help.text-center')).toContainText(/共計 \d+ 筆資料/);
    await shot(page, name, { mask: [page.locator('table tbody'), page.locator('.help.text-center')] });
}

test.describe('未登入', () => {
    test('首頁（中文）', async ({ page }) => {
        await page.goto('/zh-tw');
        await expect(page.locator('.middle-center h1')).toHaveText('物種學名管理工具');
        await shot(page, 'home-zh');
    });

    test('首頁（英文）', async ({ page }) => {
        await page.goto('/en-us');
        await expect(page.locator('.middle-center h1')).toHaveText('Scientific Names Management Tool');
        await shot(page, 'home-en');
    });

    test('登入頁', async ({ page }) => {
        await page.goto('/zh-tw/login');
        await expect(page.locator('input[type="password"]')).toBeVisible();
        await shot(page, 'login');
    });

    test('使用指南', async ({ page }) => {
        await page.goto('/zh-tw/guideline');
        await page.waitForLoadState('networkidle');
        await shot(page, 'guideline', { fullPage: true });
    });

    test('說明', async ({ page }) => {
        // 說明頁內容是嵌入的 HackMD（外部網站，會丟 JS 例外、內容也會變），換成空白頁，只比對外框
        await page.route('https://hackmd.io/**', (route) => route.fulfill({ contentType: 'text/html', body: '' }));
        await page.goto('/zh-tw/help');
        await expect(page.locator('iframe[src*="hackmd.io"]')).toBeVisible();
        await page.waitForLoadState('networkidle');
        await shot(page, 'help', { fullPage: true });
    });

    test('學名列表（搜尋結果）', async ({ page }) => {
        await listShot(page, 'taxon-names-list', `/zh-tw/taxon-names?keywords=${kwQuery}`, '/search-taxon-names');
    });

    test('文獻列表', async ({ page }) => {
        await listShot(page, 'references-list', '/zh-tw/references', '/search-references');
    });

    test('人名列表', async ({ page }) => {
        await listShot(page, 'persons-list', '/zh-tw/persons', '/search-persons');
    });

    test('學名頁（搜尋結果第一筆）', async ({ page }) => {
        await page.goto(`/zh-tw/taxon-names?keywords=${kwQuery}`);
        const link = page.locator('table tbody a.my-link[href*="/taxon-names/"]').first();
        await expect(link).toBeVisible();
        const detail = waitForApi(page, /^\/taxon-names\/\d+$/);
        await link.click();
        expect((await detail).status()).toBe(200);
        await expect(page.locator('.tabs li.is-active')).toBeVisible();
        await page.waitForLoadState('networkidle');
        await shot(page, 'taxon-name-detail');
    });
});

test.describe('登入後：新增表單', () => {
    test.use({ storageState: userState });

    // 新增文獻、學名尚未發布，底部是「存為草稿 / 確定發布」，沒有「儲存」
    const forms = [
        { name: 'person-form', path: '/zh-tw/person', button: '儲存' },
        { name: 'reference-form', path: '/zh-tw/reference', button: '存為草稿' },
        { name: 'taxon-name-form', path: '/zh-tw/taxon-name', button: '存為草稿' },
    ];

    for (const form of forms) {
        test(form.name, async ({ page }) => {
            await page.goto(form.path);
            await expect(page.getByRole('button', { name: form.button, exact: true })).toBeVisible();
            await page.waitForLoadState('networkidle');
            await shot(page, form.name, { fullPage: true });
        });
    }
});
