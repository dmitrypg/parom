import path from "node:path";
import { chromium } from "playwright-core";
import { G, PW, W, answer, ok } from "./lib.mjs";
export const PC = { width: 1280, height: 900 },
    PH = { width: 390, height: 844 };
export const br = await chromium.launch({
    channel: process.env.CHROME_PATH ? undefined : "chrome",
    executablePath: process.env.CHROME_PATH,
    headless: true,
});
let n = 0,
    failed = 0;
/** New visitor. tokens: { "proliv.staff": token } */
export async function page(viewport, tokens = {}) {
    const c = await br.newContext({
        viewport,
        locale: "ru-RU",
        acceptDownloads: true,
        hasTouch: viewport === PH,
        extraHTTPHeaders: { "X-Forwarded-For": `10.${G}.200.${++n}` },
    });
    await c.addInitScript((t) => {
        for (const k in t) localStorage.setItem(k, t[k] + "|" + (Date.now() + 35e5));
    }, tokens);
    const p = await c.newPage();
    p.errs = [];
    p.on("pageerror", (e) => p.errs.push(e.message));
    p.on("response", async (r) => {
        if (r.status() >= 500 && !p.expectErrors) p.errs.push(r.status() + " " + r.url());
        if (/\/captcha$|\/trip-api$/.test(r.url()))
            try {
                const x = await r.json();
                p.challenge = x.challenge?.id ?? (r.url().endsWith("/captcha") ? x.id : p.challenge);
            } catch {}
    });
    p.on("dialog", (d) => d.accept());
    p.setDefaultTimeout(9000);
    return p;
}
/** Digits of the picture on this page. */
export const pic = (p) => answer(p.challenge);
/** Entry to the administrator panel. */
export const login = async (p, email) => {
    await p.goto(W + "/admin");
    await p.locator(".challenge img").waitFor();
    await p.locator("[name=username]").fill(email);
    await p.locator("[name=password]").fill(PW);
    await p.locator(".challenge input").fill(pic(p));
    await p.getByRole("button", { name: "Войти", exact: true }).click();
    const d = p.locator("dialog");
    await d.getByText("Подтверждение почты").waitFor();
    await d.locator("input[name=code]").fill(await d.locator("p b").innerText());
    await d.getByRole("button", { name: "Подтвердить" }).click();
    await p.locator(".console .area").waitFor();
};
export const must = (c, m) => {
    if (!c) throw Error(m);
};
export const file = (name) => path.join(process.env.CHECK_DIR, "shots", name);
export const noScroll = async (p) => {
    const x = await p.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    must(x <= 1, "горизонтальная прокрутка " + x);
};
export async function step(name, p, fn) {
    try {
        await fn();
        ok(name, true);
    } catch (e) {
        const shot = `${G}-${++n}.png`;
        await p.screenshot({ path: file(shot) }).catch(() => {});
        // A broken page fails every next step, so those steps do not wait long.
        if (++failed >= 3) p.setDefaultTimeout(1500);
        ok(name, false, e.message.split("\n").slice(0, 3).join(" | ") + " · снимок " + shot);
    }
}
export const clean = (p, name) => ok("нет ошибок на странице: " + name, !p.errs.length, p.errs);
