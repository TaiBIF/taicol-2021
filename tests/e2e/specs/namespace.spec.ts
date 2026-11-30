import { test, expect, waitForApi, vsPick, button } from '../helpers/fixtures';
import { GENUS, PREFIX, createSpecies, uid, userApi } from '../helpers/data';
import { userState } from '../helpers/env';
import { HEADERS, buildXlsx, chooseFile, readErrorMessages } from '../helpers/excel';
import type { Page } from '@playwright/test';

test.use({ storageState: userState });
test.describe.configure({ mode: 'serial' });

const key = uid();
const title = `${PREFIX}ns ${key}`;
const folderTitle = `${PREFIX}nsfolder ${key}`;
let namespaceId = 0;
let taxa: { id: number; name: string }[] = [];
const epithet = (i: number) => taxa[i].name.split(' ')[1];
const rows = (page: Page) => page.locator('#usage-content-container .usage-row');
const listUrl = () => `/zh-tw/namespaces/${namespaceId}/usages`;
const usagesApi = () => new RegExp(`^/namespaces/${namespaceId}/usages$`);

async function openList(page: Page) {
    const load = waitForApi(page, usagesApi());
    await page.goto(listUrl());
    expect((await load).status()).toBe(200);
}

test.beforeAll(async () => {
    const api = await userApi();
    taxa = [
        await createSpecies(api, `na${key}`),
        await createSpecies(api, `nb${key}`),
        // 2、3 給 Excel 匯入用
        await createSpecies(api, `nc${key}`),
        await createSpecies(api, `nd${key}`),
    ];
    // 收藏夾放一個學名，給拖曳測試用
    const folder = await api.post('/api/favorite-folders', { data: { title: folderTitle } });
    expect(folder.ok()).toBe(true);
    const folderId = (await folder.json()).data.id;
    const item = await api.post(`/api/favorite-folders/${folderId}/items`, { data: { type: 2, id: taxa[1].id } });
    expect(item.ok()).toBe(true);
    await api.dispose();
});

test('建立名錄', async ({ page }) => {
    const list = waitForApi(page, '/namespaces');
    await page.goto('/zh-tw/namespaces');
    await list;

    await page.getByRole('button', { name: '建立名錄' }).click();
    const addRow = page.locator('table tbody tr').first();
    await addRow.getByPlaceholder('請輸入名錄名稱').fill(title);

    const res = waitForApi(page, '/namespaces', 'POST');
    await addRow.getByRole('button', { name: '儲存', exact: true }).click();
    const r = await res;
    expect(r.status()).toBe(200);
    namespaceId = (await r.json()).data.id;

    // 重新載入列表，用網址找新名錄的連結
    const reload = waitForApi(page, '/namespaces');
    await page.reload();
    await reload;
    // 子路由路徑為空，所以連結結尾會多一個 /
    const link = page.locator(`a[href$="/namespaces/${namespaceId}/usages/"]`);
    await expect(link).toBeVisible();
    await expect(link).toContainText(title);
    await link.click();
    await expect(page).toHaveURL(new RegExp(`${listUrl()}/?$`));
});

test('名錄內加入學名', async ({ page }) => {
    expect(namespaceId, '需先建立名錄').toBeGreaterThan(0);
    await openList(page);
    await expect(rows(page)).toHaveCount(0);

    await vsPick(page.locator('.taxon-name-column'), taxa[0].name, { text: taxa[0].name, api: '/taxon-names' });
    const saved = waitForApi(page, `/namespaces/${namespaceId}/usages`, 'POST');
    const reload = waitForApi(page, usagesApi());
    await button(page, '加入').click();
    expect((await saved).status()).toBe(200);
    await reload;
    await expect(rows(page)).toHaveCount(1);
    await expect(rows(page).nth(0)).toContainText(epithet(0));
});

test('從收藏面板拖曳學名進名錄', async ({ page }) => {
    await openList(page);
    await expect(rows(page)).toHaveCount(1);

    const panel = page.locator('.panel');
    await panel.getByText(folderTitle).click();
    const item = panel.locator('.draggable-container[data-type="taxon-name"] > div').filter({ hasText: epithet(1) });
    await expect(item).toBeVisible();

    const from = await item.boundingBox();
    const to = await rows(page).nth(0).boundingBox();
    expect(from && to).toBeTruthy();

    const saved = waitForApi(page, `/namespaces/${namespaceId}/usages`, 'POST');
    await page.mouse.move(from!.x + from!.width / 2, from!.y + from!.height / 2);
    await page.mouse.down();
    await page.mouse.move(to!.x + 20, to!.y + to!.height - 2, { steps: 20 });
    await page.mouse.up();
    expect((await saved).status()).toBe(200);

    await openList(page);
    await expect(rows(page)).toHaveCount(2);
    await expect(page.locator('#usage-content-container')).toContainText(epithet(1));
});

test('匯出分類群（xlsx）', async ({ page }) => {
    await openList(page);
    const res = waitForApi(page, `/export/namespaces/${namespaceId}/usages`);
    const download = page.waitForEvent('download');
    await page.getByRole('button', { name: '匯出分類群', exact: true }).click();

    const r = await res;
    expect(r.status()).toBe(200);
    expect(r.headers()['content-type']).toMatch(/spreadsheet|excel|octet-stream/);
    expect((await download).suggestedFilename()).toBe(`${title}.xlsx`);
});

// ---- Excel 匯入分類群（上傳 → worker 背景處理 → modal 每 3 秒輪詢）----

const modal = (page: Page) => page.locator('.modal.is-active');
const importApi = () => `/import/namespaces/${namespaceId}/usages`;
const usageRow = (row: Record<string, string | number>) => ({ nomenclature: 'ICZN', rank: 'species', ...row });

/** 開「匯入分類群」modal → 選檔 → 按匯入 → 202 */
async function importExcel(page: Page, filename: string, rows: Record<string, string | number>[]) {
    await openList(page);
    const latest = waitForApi(page, '/import/logs/latest');
    await page.getByRole('button', { name: '匯入分類群', exact: true }).click();
    await latest;

    await chooseFile(page, await buildXlsx(filename, HEADERS.usage, rows.map(usageRow)), modal(page));
    const res = waitForApi(page, importApi(), 'POST');
    await modal(page).getByRole('button', { name: '匯入', exact: true }).click();
    const r = await res;
    expect(r.status(), await r.text()).toBe(202);
}

test('Excel 匯入分類群', async ({ page }) => {
    test.setTimeout(120_000);
    await importExcel(page, `${PREFIX}usages.xlsx`, [
        {
            name: taxa[2].name,
            usage_status: 'accepted',
            is_in_taiwan: 1,
            common_name: `E2E俗名${key}(繁體中文,Taiwan)`,
        },
        // 縮排的無效名 → 歸在上一筆有效名底下
        { name: taxa[3].name, usage_status: 'not-accepted', is_indent: 1 },
    ]);

    // 成功後 modal 自動關閉並重新載入列表
    const reload = waitForApi(page, usagesApi());
    await expect(page.getByText('成功匯入 2 筆').first()).toBeVisible({ timeout: 90_000 });
    await reload;
    await expect(modal(page)).toHaveCount(0);
    await expect(rows(page)).toHaveCount(4);
    const list = page.locator('#usage-content-container');
    await expect(list).toContainText(epithet(2));
    await expect(list).toContainText(epithet(3));
});

test('Excel 匯入資料錯誤：下載錯誤檔', async ({ page }) => {
    test.setTimeout(120_000);
    await importExcel(page, `${PREFIX}usages-error.xlsx`, [
        { name: taxa[2].name, usage_status: 'no-such-status', is_in_taiwan: 1 },
    ]);

    const card = modal(page).locator('.border-red-300', { hasText: '匯入失敗' });
    await expect(card).toBeVisible({ timeout: 90_000 });
    await expect(card).toContainText('匯入資料有誤，請下載錯誤檔查看標記');

    const download = page.waitForEvent('download');
    await card.getByRole('link', { name: '下載錯誤檔' }).click();
    const messages = await readErrorMessages(await download);
    expect(messages[0]).toContain('usage_status 錯誤');

    const dismiss = waitForApi(page, /^\/import\/logs\/\d+\/dismiss$/, 'POST');
    await card.getByRole('button', { name: '取消 / 不再顯示' }).click();
    expect((await dismiss).status()).toBe(200);
    await expect(card).toBeHidden();

    // 沒有寫入任何 usage
    await modal(page).getByRole('button', { name: '關閉', exact: true }).click();
    await openList(page);
    await expect(rows(page)).toHaveCount(4);
});

test('Excel 匯入含未建立的學名：批次新增學名後繼續匯入', async ({ page }) => {
    test.setTimeout(150_000);
    const s1 = `ne${key}`;
    const newName = `${GENUS} ${s1}`;
    await importExcel(page, `${PREFIX}usages-new-name.xlsx`, [
        { name: newName, usage_status: 'accepted', is_in_taiwan: 2 },
    ]);

    // 比對不到的學名 → awaiting_names，modal 關閉並導到批次新增學名頁
    const names = waitForApi(page, `/namespaces/${namespaceId}/names`);
    await expect(page).toHaveURL(new RegExp(`/namespaces/${namespaceId}/names\\?import_log_id=\\d+`), { timeout: 90_000 });
    expect((await names).status()).toBe(200);

    const row = page.locator('table tbody tr');
    await expect(row).toHaveCount(1);
    // 學名、屬名、種小名由後端拆好帶入
    const inputs = row.locator('input.input');
    await expect(inputs.nth(0)).toHaveValue(newName);
    await expect(inputs.nth(1)).toHaveValue(GENUS);
    await expect(inputs.nth(2)).toHaveValue(s1);

    const submit = waitForApi(page, `/namespaces/${namespaceId}/import/nameandusage`, 'POST');
    await page.getByRole('button', { name: '確認新增學名並繼續匯入異名表', exact: true }).click();
    expect((await submit).status()).toBe(200);

    // 回到名錄 usage 列表（帶 poll_log，列表頁讀到後會馬上從網址拿掉），modal 接續輪詢：建名 → 重跑匯入 → 完成
    await expect(page).toHaveURL(new RegExp(`${listUrl()}/?(\\?|$)`));
    // worker 很快就做完，modal 可能一打開就關閉，所以不檢查 modal，只看成功提示
    const reload = waitForApi(page, usagesApi());
    await expect(page.getByText('成功匯入 1 筆').first()).toBeVisible({ timeout: 120_000 });
    await reload;
    await expect(rows(page)).toHaveCount(5);
    await expect(page.locator('#usage-content-container')).toContainText(s1);
});
