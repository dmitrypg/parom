import { client, staff, rq, day, deps, sql, id, newIp, PW, W, ok, end, today } from "./lib.mjs";
import { PC, PH, br, clean, file, must, noScroll, page, pic, step } from "./browser.mjs";
import fs from "node:fs";
const tabs = ["Обзор", "Расписание", "Квоты и резерв", "Билеты и пассажиры", "Отчёты", "QR-контроль"];
async function desk(vp, tag, email) {
    const p = await page(vp);
    const nav = async (n) => {
        if (vp === PH) await p.locator(".hamb").click();
        await p.locator(".rail button", { hasText: n }).click();
        await p.locator(".area").waitFor();
    };
    await step(tag + " вход паролем и картинкой", p, async () => {
        await p.goto(W + "/staff");
        await p.locator(".challenge img").waitFor();
        await p.locator("[name=username]").fill(email);
        await p.locator("[name=password]").fill(PW);
        await p.locator(".challenge input").fill(pic(p));
        await p.getByRole("button", { name: "Войти", exact: true }).click();
        await p.locator(".console .area").waitFor();
    });
    await step(tag + " фильтр: все, " + day(1), p, async () => {
        const f = p.locator(".filters select");
        await f.nth(0).selectOption("-1");
        await f.nth(1).selectOption("-1");
        await p.waitForTimeout(1200);
        await p.locator(".area").waitFor();
    });
    const vis = [];
    for (const n of tabs) {
        await step(tag + " вкладка " + n, p, async () => {
            if (vp === PH) await p.locator(".hamb").click();
            const b = p.locator(".rail button", { hasText: n });
            const c = await b.count();
            if (vp === PH) await p.locator(".hamb").click();
            if (!c) {
                return;
            }
            vis.push(n);
            await nav(n);
            await p.waitForTimeout(400);
            await noScroll(p);
        });
    }
    return { p, nav, vis };
}
async function main() {
    const { p, nav } = await desk(PC, "s", "s1@example.test");
    const em = `bt${process.pid}@example.test`;
    let no;
    await step("оформить билет с почтой", p, async () => {
        await nav("Билеты и пассажиры");
        const f = p.locator("form", { hasText: "Оформить билет" });
        await f.locator("[name=email]").fill(em);
        await f.locator("[name=n]").fill("3");
        await p.getByRole("button", { name: "Оформить билет" }).click();
        await p.getByText("Подтвердите согласие").waitFor();
        must((await f.locator("[name=email]").inputValue()) === em, "форма сброшена");
        await f.locator("[name=consent]").check();
        await p.getByRole("button", { name: "Оформить билет" }).click();
        await p.locator("dialog .pass svg").waitFor();
        no = (await p.locator("dialog .pass strong").innerText()).match(/№ (\S+)/)[1];
        return no;
    });
    const tk = sql(`select token from ticket where number='${no}'`);
    const back = today(sql(`select departure_id from ticket where number='${no}'`));
    await step("контроль посадки вручную", p, async () => {
        await p.locator("dialog").getByRole("button", { name: "В панель" }).click();
        await nav("QR-контроль");
        await p.getByRole("button", { name: /Проверить билет/ }).click();
        await p.waitForTimeout(500);
        const d = p.locator("dialog");
        const i = d.locator("input:not([type=file])").first();
        await i.fill(tk);
        await d
            .getByRole("button", { name: /Проверить/ })
            .first()
            .click();
        await d.getByText("Билет действителен").waitFor();
        await d.getByLabel("Уменьшить").click();
        await d.getByRole("button", { name: /Подтвердить посадку/ }).click();
        await d.getByText("Посадка подтверждена").first().waitFor();
        must(sql(`select boarded from ticket where number='${no}'`) == "2", "в базе не 2");
    });
    back();
    await step("чужой код: красный отказ", p, async () => {
        const d = p.locator("dialog");
        const nx = d.getByRole("button", { name: "Следующий билет" });
        if (await nx.count()) await nx.click();
        await d.locator("input:not([type=file])").first().fill(id());
        await d
            .getByRole("button", { name: /Проверить/ })
            .first()
            .click();
        await d.getByText("Билет не найден").first().waitFor();
        await d.getByLabel("Закрыть").click();
    });
    await step("резерв: квота, причина, освобождение", p, async () => {
        if (!(await p.locator(".console").count())) await p.getByRole("button", { name: "Продолжить работу" }).click();
        await p.locator(".area").waitFor();
        const f = p.locator(".filters select");
        await f.nth(0).selectOption("1");
        await p.waitForTimeout(900);
        await nav("Квоты и резерв");
        await p.getByText(/Осталось \d+ из \d+ по квоте/).waitFor();
        await p.locator("[name=n]").fill("2");
        await p.getByRole("button", { name: "Запросить резерв" }).click();
        await p.getByText("Места закреплены за вами").waitFor();
        await p.locator("[name=n]").fill("9");
        await p.getByRole("button", { name: "Отправить на согласование" }).waitFor();
        await p.locator("[name=reason]").fill("Группа");
        await p.getByRole("button", { name: "Отправить на согласование" }).click();
        await p.getByText("Места пока не держим").first().waitFor();
        await p.getByRole("button", { name: "Отозвать" }).first().click();
        await p.getByText("Запрос отозван").waitFor();
        await p.getByRole("button", { name: "Освободить" }).first().click();
        await p.getByText("Освобождён").first().waitFor();
    });
    await step("отчёты: xlsx и csv", p, async () => {
        await nav("Отчёты");
        const out = [];
        const o = await p.locator("select[name=report] option").allInnerTexts();
        for (const r of o) {
            await p.locator("select[name=report]").selectOption(r);
            await p.waitForTimeout(150);
            out.push(r + ": " + (await p.locator(".area p b").allInnerTexts()).join());
        }
        for (const e of ["XLSX", "CSV"]) {
            const w = p.waitForEvent("download");
            await p.getByRole("button", { name: e }).click();
            const f = await w;
            await f.saveAs(file(f.suggestedFilename()));
            out.push(f.suggestedFilename());
        }
        must(out.length === 8, out.join());
    });
    await step("обрыв связи: повтор не создаёт второй билет", p, async () => {
        await nav("Билеты и пассажиры");
        const e2 = `dup${process.pid}@example.test`;
        const f = p.locator("form", { hasText: "Оформить билет" });
        await f.locator("[name=email]").fill(e2);
        await f.locator("[name=consent]").check();
        let once = true;
        await p.route("**/api/v1/staff/tickets", async (r) => {
            if (r.request().method() === "POST" && once) {
                once = false;
                await r.fetch();
                await r.abort();
            } else await r.continue();
        });
        await p.getByRole("button", { name: "Оформить билет" }).click();
        await p.waitForTimeout(2500);
        await p.getByRole("button", { name: "Оформить билет" }).click();
        await p.locator("dialog .pass svg").waitFor();
        const n = sql(`select count(*) from ticket where email='${e2}'`);
        must(n == "1", "создано билетов: " + n);
    });
    clean(p, "сотрудник");
}
await Promise.all([
    main(),
    desk(PH, "sp", "s3@example.test").then(({ p, vis }) => {
        ok("без права нет вкладки «Отчёты»", vis.join() === tabs.filter((x) => x !== "Отчёты").join(), vis);
        clean(p, "телефон");
    }),
]);
await br.close();
end();
