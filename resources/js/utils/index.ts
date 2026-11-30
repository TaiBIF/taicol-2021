import { createToastInterface } from 'vue-toastification';
import InfoToast from '../components/toasts/info.vue';
import toastOptions from '../toastOptions';

export const renderMarkdown = (string) => string.replace(/_([a-zA-Z]*)_/g, '<i>$1</i>');
export const getBase64 = (file) => new Promise((resolve, reject) => {
    if (!file) {
        resolve(null);
    }

    const reader = new FileReader();
    reader.readAsDataURL(file);
    reader.onload = () => resolve(reader.result);
    reader.onerror = (error) => reject(error);
});

// 只建立一次。createToastInterface(options) 每次都會再掛一個容器，
// 且 app.js 的 Vue.use(Toast, toastOptions) 已把 eventBus 寫進同一個 toastOptions 物件，
// 所有容器共用同一個 eventBus：第 N 次通知會疊出 N+1 個相同的提示（位置重疊，肉眼看起來像一個）。
// 改用 plugin 的 eventBus、不再掛新容器。
let toast: ReturnType<typeof createToastInterface> | null = null;

export const openNotify = (message, type = 'is-success') => {
    if (!toast) {
        toast = (toastOptions as any).eventBus
            ? createToastInterface((toastOptions as any).eventBus)
            : createToastInterface(toastOptions);
    }
    toast({ component: InfoToast, props: { message, type } });
};

export const truncate = (str, n, useWordBoundary) => {
    if (str.length <= n) {
        return str;
    }
    const subString = str.slice(0, n - 1); // the original check
    return `${useWordBoundary ? subString.slice(0, subString.lastIndexOf(' ')) : subString}…`;
};
