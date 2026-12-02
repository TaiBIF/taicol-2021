import path from 'node:path';
import { fileURLToPath } from 'node:url';
import dotenv from 'dotenv';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
dotenv.config({ path: path.join(root, '.env'), quiet: true });

const required = (key: string): string => {
    const value = process.env[key];
    if (!value) {
        throw new Error(`tests/e2e/.env 缺少 ${key}`);
    }
    return value;
};

export const env = {
    baseURL: (process.env.BASE_URL || 'https://staging.taicol.tw').replace(/\/$/, ''),
    keyword: process.env.E2E_KEYWORD || 'Pica',
    get user() {
        return { email: required('E2E_USER'), password: required('E2E_PASS') };
    },
    get admin() {
        return { email: required('E2E_ADMIN'), password: required('E2E_ADMIN_PASS') };
    },
};

export const authDir = path.join(root, '.auth');
export const userState = path.join(authDir, 'user.json');
export const adminState = path.join(authDir, 'admin.json');
