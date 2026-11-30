import ExcelJS from 'exceljs';
import type { APIRequestContext, Download, Page } from '@playwright/test';
import { expect } from './fixtures';

/**
 * 匯入用 Excel 在測試執行時產生（每次資料不同，避免與上一輪重複而被擋）。
 * 欄名依各匯入頁上的說明表頭；名錄 usage 依 public/example/usage-import.xlsx 的 template 工作表。
 */
export const HEADERS = {
    person: [
        'last_name', 'first_name', 'middle_name', 'original_full_name', 'abbreviation_name', 'other_names',
        'year_birth', 'year_death', 'year_publication', 'country_name', 'biology_departments', 'biological_group',
    ],
    reference: [
        'type', 'authors', 'publish_year', 'article_title', 'book_title', 'book_abbreviation', 'volume', 'issue',
        'book_volume', 'edition', 'page_range', 'chapter', 'article_number', 'doi', 'url', 'language', 'copyright', 'note',
    ],
    taxonName: [
        'nomenclature', 'rank', 'latin_name', 'latin_genus', 'latin_s1', 's2_rank', 'latin_s2', 'original_name',
        'original_name_author', 'original_name_author_id', 'original_name_exauthor', 'original_name_exauthor_id',
        'formatted_authors', 'name_authors', 'name_authors_id', 'name_ex_authors', 'name_ex_authors_id',
        'reference_name', 'reference_id', 'page', 'cite_figure', 'year', 'note', 'kingdom_name',
    ],
    // 範本欄名原文就是 parant_taxon（後端也用這個名稱讀）
    usage: [
        'nomenclature', 'rank', 'name', 'authors', 'parant_taxon', 'usage_status', 'is_title', 'is_indent',
        'indications', 'usage_references', 'common_name', 'is_in_taiwan', 'distribution_in_tw', 'is_endemic',
        'alien_type', 'is_fossil', 'is_terrestrial', 'is_freshwater', 'is_brackish', 'is_marine', 'alien_status_note',
        'is_new_record', 'description', 'diagnosis', 'distribution', 'etymology', 'habitat', 'substrata',
        'measurements', 'coloration', 'other_examined_material', 'custom_field1', 'custom_field2', 'custom_field3',
        'custom_field4', 'custom_field5', 'note',
    ],
} as const;

type Row = Record<string, string | number>;

/** 產生 xlsx（第一個工作表、第一列為表頭），回傳給 setInputFiles 用的物件 */
export async function buildXlsx(name: string, headers: readonly string[], rows: Row[]) {
    const wb = new ExcelJS.Workbook();
    const ws = wb.addWorksheet('template');
    ws.addRow([...headers]);
    for (const row of rows) {
        for (const k of Object.keys(row)) {
            if (!headers.includes(k)) throw new Error(`${name}：表頭沒有 ${k}`);
        }
        ws.addRow(headers.map((h) => row[h] ?? null));
    }
    const buffer = Buffer.from(await wb.xlsx.writeBuffer());
    return {
        name,
        mimeType: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        buffer,
    };
}

/** 讀錯誤檔：回傳 error_message 欄（依列序，不含表頭） */
export async function readErrorMessages(download: Download): Promise<string[]> {
    const wb = new ExcelJS.Workbook();
    const buf = await streamToBuffer(await download.createReadStream());
    // exceljs 的型別宣告還是舊版 Buffer，傳 ArrayBuffer 避開型別不相容
    await wb.xlsx.load(buf.buffer.slice(buf.byteOffset, buf.byteOffset + buf.byteLength) as ArrayBuffer);
    const ws = wb.worksheets[0];
    const header = (ws.getRow(1).values as unknown[]).map((v) => String(v ?? ''));
    const col = header.indexOf('error_message');
    expect(col, '錯誤檔要有 error_message 欄').toBeGreaterThan(0);
    const messages: string[] = [];
    for (let r = 2; r <= ws.rowCount; r++) {
        messages.push(String(ws.getRow(r).getCell(col).value ?? ''));
    }
    return messages;
}

async function streamToBuffer(stream: NodeJS.ReadableStream): Promise<Buffer> {
    const chunks: Buffer[] = [];
    for await (const chunk of stream) chunks.push(Buffer.from(chunk as Buffer));
    return Buffer.concat(chunks);
}

/** 匯入類型（/api/import/logs/latest 的 type） */
export type ImportType = 'person' | 'reference' | 'taxon_name' | 'namespace_usage';

/**
 * 開始前清掉該帳號上一輪留下的匯入紀錄：
 * 失敗未關閉的會讓頁面一進來就顯示失敗卡片；處理中的會讓新上傳回 409。
 */
export async function clearLatestImport(api: APIRequestContext, type: ImportType, namespaceId?: number) {
    const params: Record<string, string | number> = { type };
    if (namespaceId) params.namespace_id = namespaceId;
    // 失敗 / 待補學名的逐筆關閉，處理中的等它結束；直到 latest 回 null
    await expect.poll(async () => {
        const { data } = await (await api.get('/api/import/logs/latest', { params })).json();
        if (!data) return 'clear';
        if (data.status === 'pending' || data.status === 'processing') return `#${data.id} 處理中`;
        await api.post(`/api/import/logs/${data.id}/dismiss`);
        return `#${data.id} 已關閉`;
    }, { message: `清除 ${type} 匯入紀錄（有匯入仍在處理中）`, timeout: 60_000, intervals: [1_000, 3_000] }).toBe('clear');
}

/** 匯入頁 / 匯入 modal 內選檔（頁面上只有一個 file input） */
export async function chooseFile(page: Page, file: Awaited<ReturnType<typeof buildXlsx>>, scope = page.locator('body')) {
    await scope.locator('input[type="file"]').setInputFiles(file);
}
