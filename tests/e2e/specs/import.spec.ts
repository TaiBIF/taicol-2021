import { test, expect, waitForApi } from '../helpers/fixtures';
import { GENUS, PREFIX, adminApi, uid } from '../helpers/data';
import { adminState } from '../helpers/env';
import { HEADERS, buildXlsx, chooseFile, clearLatestImport, readErrorMessages, type ImportType } from '../helpers/excel';
import type { Page } from '@playwright/test';

/**
 * 管理員匯入人名 / 文獻 / 學名（頁面上傳 → worker 背景處理 → 頁面每 3 秒輪詢）。
 * 依序執行：文獻的作者用前面匯入的人名，學名的作者也是同一人，用來確認前一步真的寫進 DB。
 * 取消與重複送出（409）時間點無法控制，由 PHPUnit（T2）測。
 */
test.use({ storageState: adminState });
test.describe.configure({ mode: 'serial' });
// 包含等 worker 處理的時間
test.setTimeout(120_000);

const key = uid();
const lastName = `${PREFIX}imp${key}`;
const fullName = `${lastName} Imported`;
const bookTitle = `${PREFIX}ImpBook ${key}`;
const s1 = `im${key}`;
const taxonName = `${GENUS} ${s1}`;
let personId = 0;

const pages: Record<'person' | 'reference' | 'taxonName', { path: string; api: string; type: ImportType }> = {
    person: { path: '/zh-tw/admin/persons-import', api: '/import/persons', type: 'person' },
    reference: { path: '/zh-tw/admin/references-import', api: '/import/references', type: 'reference' },
    taxonName: { path: '/zh-tw/admin/taxon-names-import', api: '/import/taxon-names', type: 'taxon_name' },
};

/** 清掉上一輪留下的紀錄後開匯入頁（頁面進來會打 latest） */
async function openImportPage(page: Page, which: keyof typeof pages) {
    const api = await adminApi();
    await clearLatestImport(api, pages[which].type);
    await api.dispose();

    const latest = waitForApi(page, '/import/logs/latest');
    await page.goto(pages[which].path);
    expect((await latest).status()).toBe(200);
}

/** 選檔 → 按匯入 → 202 */
async function upload(page: Page, which: keyof typeof pages, file: Awaited<ReturnType<typeof buildXlsx>>) {
    await chooseFile(page, file);
    const res = waitForApi(page, pages[which].api, 'POST');
    await page.getByRole('button', { name: '匯入', exact: true }).click();
    const r = await res;
    expect(r.status(), await r.text()).toBe(202);
}

/** 失敗卡片 → 下載錯誤檔、檢查第一筆的錯誤訊息 → 關閉卡片 */
async function expectErrorFile(page: Page, expected: RegExp) {
    const card = page.locator('.border-red-300', { hasText: '匯入失敗' });
    await expect(card).toBeVisible({ timeout: 90_000 });
    await expect(card).toContainText('匯入資料有誤，請下載錯誤檔查看標記');

    const download = page.waitForEvent('download');
    await card.getByRole('link', { name: '下載錯誤檔' }).click();
    const messages = await readErrorMessages(await download);
    expect(messages[0]).toMatch(expected);

    const dismiss = waitForApi(page, /^\/import\/logs\/\d+\/dismiss$/, 'POST');
    await card.getByRole('button', { name: '取消 / 不再顯示' }).click();
    expect((await dismiss).status()).toBe(200);
    await expect(card).toBeHidden();
}

// 舊版完成時會跳出兩個相同的提示（見交接文件），只看第一個
const success = (page: Page) => expect(page.getByText('成功匯入 1 筆').first()).toBeVisible({ timeout: 90_000 });

test.describe('人名匯入', () => {
    test('成功', async ({ page }) => {
        await openImportPage(page, 'person');
        await upload(page, 'person', await buildXlsx(`${PREFIX}persons.xlsx`, HEADERS.person, [{
            last_name: lastName,
            first_name: 'Imported',
            original_full_name: fullName,
            country_name: '臺灣',
            biology_departments: 'animalia',
        }]));
        await success(page);

        const api = await adminApi();
        const list = await (await api.get('/api/persons', { params: { keyword: lastName } })).json();
        await api.dispose();
        const person = list.find((p: { lastName?: string; last_name?: string }) => (p.lastName ?? p.last_name) === lastName);
        expect(person, `搜尋不到匯入的人名 ${lastName}`).toBeTruthy();
        personId = person.id;
    });

    test('資料錯誤：下載錯誤檔', async ({ page }) => {
        await openImportPage(page, 'person');
        await upload(page, 'person', await buildXlsx(`${PREFIX}persons-error.xlsx`, HEADERS.person, [{
            last_name: `${lastName}x`,
            country_name: 'E2E國',
        }]));
        await expectErrorFile(page, /姓與名皆為必填.*國籍 格式錯誤：E2E國/);
    });
});

test.describe('文獻匯入', () => {
    test('成功（作者為匯入的人名）', async ({ page }) => {
        expect(personId, '需先跑人名匯入').toBeGreaterThan(0);
        await openImportPage(page, 'reference');
        await upload(page, 'reference', await buildXlsx(`${PREFIX}references.xlsx`, HEADERS.reference, [{
            type: '書籍',
            authors: fullName,
            publish_year: 2026,
            book_title: bookTitle,
            language: '英文',
        }]));
        await success(page);

        const api = await adminApi();
        const refs = await (await api.get(`/api/persons/${personId}/references`)).text();
        await api.dispose();
        expect(refs).toContain(bookTitle);
    });

    test('資料錯誤：下載錯誤檔', async ({ page }) => {
        await openImportPage(page, 'reference');
        await upload(page, 'reference', await buildXlsx(`${PREFIX}references-error.xlsx`, HEADERS.reference, [{
            type: '雜誌',
            authors: fullName,
            publish_year: 2026,
            book_title: `${bookTitle}x`,
        }]));
        await expectErrorFile(page, /文獻類型 格式錯誤/);
    });
});

test.describe('學名匯入', () => {
    test('成功（作者為匯入的人名）', async ({ page }) => {
        expect(personId, '需先跑人名匯入').toBeGreaterThan(0);
        await openImportPage(page, 'taxonName');
        await upload(page, 'taxonName', await buildXlsx(`${PREFIX}taxon-names.xlsx`, HEADERS.taxonName, [{
            nomenclature: 'ICZN',
            rank: 'species',
            latin_name: taxonName,
            latin_genus: GENUS,
            latin_s1: s1,
            name_authors: fullName,
        }]));
        await success(page);

        const api = await adminApi();
        // 與人名頁「學名」分頁相同的查詢
        const names = await (await api.get('/api/search-taxon-names', {
            params: { keywords: `person_id: ${personId}`, strict: 0, page: 1 },
        })).text();
        await api.dispose();
        expect(names).toContain(taxonName);
    });

    test('資料錯誤：下載錯誤檔', async ({ page }) => {
        await openImportPage(page, 'taxonName');
        await upload(page, 'taxonName', await buildXlsx(`${PREFIX}taxon-names-error.xlsx`, HEADERS.taxonName, [{
            nomenclature: 'ICZN',
            rank: 'no-such-rank',
            latin_name: `${GENUS} ix${key}`,
        }]));
        await expectErrorFile(page, /rank 錯誤/);
    });
});
