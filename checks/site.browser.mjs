import { client, rq, day, deps, sql, id, newIp, W, ok, end, admin, keyOf as key } from "./lib.mjs";
import { PC, PH, br, clean, file, must, noScroll, page, pic, step } from "./browser.mjs";
const D = (await deps(day(1))).filter((x) => x.freeSeats > 12);
async function guest(vp, tag) {
    const p = await page(vp);
    const em = `g${tag}${process.pid}@example.test`;
    await step(tag + " главная", p, async () => {
        await p.goto(W + "/");
        await p.locator(".times button:enabled").first().waitFor();
        await noScroll(p);
    });
    await step(tag + " переключение", p, async () => {
        for (const x of ["Электропоезд", "Катер", "Паром"]) {
            await p.locator(".transport button", { hasText: x }).click();
            await p.locator(".times button").first().waitFor();
        }
        await p.getByRole("button", { name: "Тамань — Керчь" }).click();
        await p.waitForTimeout(700);
        const t = await p.locator(".info h3").first().innerText();
        must(/Тамань/.test(t), t);
        await p.getByRole("button", { name: "Керчь — Тамань" }).click();
        await p.locator(".times button:enabled").first().waitFor();
        await p.getByText("Прибытие: Морской вокзал, Тамань").waitFor();
    });
    await step(tag + " дата без рейсов", p, async () => {
        await p.locator("input[type=date]").fill("2028-01-01");
        await p.getByText("На эту дату рейсов нет").waitFor();
        await p.locator("input[type=date]").fill(day(1));
        await p.locator(".times button:enabled").first().waitFor();
    });
    await step(tag + " бронь гостем с кодом", p, async () => {
        const mail = p.locator("#book input[type=email]");
        const ro = await mail.getAttribute("readonly");
        const val = await mail.inputValue();
        await p.getByLabel("Увеличить").click();
        for (const c of await p.locator("#book .checks input").all()) await c.check();
        await p.locator("#book .challenge img").waitFor();
        if (ro === null) await mail.fill(em);
        await p.locator("#book .challenge input").fill(pic(p));
        const h = await p.locator("#book button.primary").isEnabled();
        must(h, "кнопка брони закрыта");
        await p.locator("#book button.primary").click();
        const d = p.locator("dialog");
        await d.getByText("Подтверждение почты").waitFor();
        await d.locator("input[name=code]").fill(await d.locator("p b").innerText());
        await d.getByRole("button", { name: "Подтвердить и забронировать" }).click();
        await d.locator(".pass svg").waitFor();
        await noScroll(p);
    });
    await step(tag + " сохранить билет", p, async () => {
        const w = p.waitForEvent("download");
        await p.getByRole("button", { name: "Сохранить билет" }).click();
        const f = await w;
        await f.saveAs(file(`${tag}-saved.png`));
    });
    await step(tag + " отправить ещё раз", p, async () => {
        await p.getByRole("button", { name: /Повторить отправку/ }).click();
        await p.getByText(/добавлена в очередь/).waitFor();
    });
    await step(tag + " отмена и QR отменённого", p, async () => {
        const d = p.locator("dialog");
        await d.getByRole("button", { name: "Отменить бронь" }).click();
        await d.locator("button.danger").click();
        await d.getByText("места освобождены").waitFor();
        await d.getByRole("button", { name: "История" }).click();
        await d.locator(".line").first().getByRole("button", { name: "Билет" }).click();
        await d.locator(".pass").waitFor();
        const q = await d.locator(".pass svg").count();
        const c = await d.getByText("Код для ручной проверки").count();
        must(!q, "у отменённого билета показан QR (" + q + "), код для ручной проверки (" + c + ")");
    });
    await step(tag + " выход", p, async () => {
        const d = p.locator("dialog");
        await d.getByRole("button", { name: "Мои билеты" }).click();
        await d.getByRole("button", { name: "Выйти" }).click();
        await p.waitForTimeout(800);
        must(!(await p.evaluate(() => localStorage.getItem("proliv.passenger"))), "токен остался");
    });
    clean(p, tag);
    await p.context().close();
}
async function offers() {
    const OW = await admin("owner-site@example.test");
    const T = await client(`of${process.pid}@example.test`);
    newIp();
    const d5 = (await deps(day(13))).filter((y) => y.freeSeats > 5).map((y) => y.departure);
    const t = (await rq("POST", "/tickets", { departureId: d5[0].id, passengers: 1 }, T, id())).b;
    await OW("offer", { request: id(), d: day(13), id: t.number, key: key(d5[1]) });
    const p = await page(PH, { "proliv.passenger": T });
    await step("предложение: виден и отклоняется", p, async () => {
        await p.goto(W + "/?cabinet=1");
        const d = p.locator("dialog");
        await d.getByText("Предложен перенос").waitFor();
        await d.getByRole("button", { name: "Отклонить" }).click();
        await d.getByText("Предложен перенос").waitFor({ state: "hidden" });
    });
    await OW("offer", { request: id(), d: day(13), id: t.number, key: key(d5[1]) });
    await step("предложение: принять", p, async () => {
        await p.reload();
        const d = p.locator("dialog");
        await d.getByRole("button", { name: "Подтвердить перенос" }).click();
        await d.locator(".pass svg").waitFor();
    });
    const t2 = (await rq("POST", "/tickets", { departureId: d5[0].id, passengers: 1 }, T, id())).b;
    await OW("offer", { request: id(), d: day(13), id: t2.number, key: key(d5[2]) });
    await OW("batch", { request: id(), d: day(13), keys: [key(d5[2])], patch: { status: "Отменён" } });
    await step("предложен отменённый рейс", p, async () => {
        await p.goto(W + "/?cabinet=1");
        const d = p.locator("dialog");
        await d.locator(".line").first().waitFor();
        await p.waitForTimeout(500);
        const c = await d.getByText("Предложен перенос").count();
        must(!c, "кнопка «Подтвердить перенос» на отменённый рейс");
    });
    await step("сбой сервера: сообщение и «Повторить»", p, async () => {
        const q = await page(PH);
        q.expectErrors = true;
        await q.route("**/api/v1/departures**", (r) =>
            r.fulfill({
                status: 500,
                contentType: "application/json",
                body: '{"error":"Ошибка сервера. Повторите запрос.","violations":{}}',
            }),
        );
        await q.goto(W + "/");
        await q.waitForTimeout(2500);
        const txt = await q.locator("main").innerText();
        const m = /Ошибка сервера/.test(txt),
            b = await q.getByRole("button", { name: /Повторить/ }).count();
        if (b) {
            await q.unroute("**/api/v1/departures**");
            await q.getByRole("button", { name: /Повторить/ }).click();
            await q.locator(".times button:enabled").first().waitFor();
            must(!(await q.getByText("Ошибка сервера").count()), "сообщение осталось");
        }
        await q.unrouteAll({ behavior: "ignoreErrors" });
        await q.context().close();
        must(m && b, `сообщение=${m} кнопка=${b}; ${/Загрузка рейсов/.test(txt) ? "висит «Загрузка рейсов…»" : ""}`);
    });
    await step("транспорт только выбранного направления", p, async () => {
        const q = await page(PH);
        await q.route("**/api/v1/site", async (r) => {
            const x = await r.fetch(),
                b = await x.json();
            b.boardingPoints = b.boardingPoints.filter((y) => !(y.direction.id === 1 && y.transport.id === 1));
            for (const y of b.boardingPoints) if (y.transport.id === 2) y.parking = y.distance = "";
            await r.fulfill({ response: x, json: b });
        });
        await q.goto(W + "/");
        await q.locator(".transport button[aria-pressed=true]", { hasText: "Электропоезд" }).waitFor();
        await q.locator(".times button:enabled").first().waitFor();
        must((await q.locator(".transport button").count()) === 2, "видов не два");
        must(!(await q.getByText("Парковка").count()), "пустая парковка показана");
        await q.getByRole("button", { name: "Тамань — Керчь" }).click();
        await q.locator(".transport button", { hasText: "Паром" }).waitFor();
        await q.unrouteAll({ behavior: "ignoreErrors" });
        await q.context().close();
    });
    await step("направление без рейсов", p, async () => {
        const q = await page(PC);
        await q.route("**/api/v1/site", async (r) => {
            const x = await r.fetch(),
                b = await x.json();
            b.boardingPoints = b.boardingPoints.filter((y) => y.direction.id !== 1);
            await r.fulfill({ response: x, json: b });
        });
        await q.goto(W + "/");
        await q.getByText("По этому направлению рейсов нет").waitFor();
        clean(q, "направление без рейсов");
        await q.unrouteAll({ behavior: "ignoreErrors" });
        await q.context().close();
    });
    clean(p, "предложения");
}
await Promise.all([guest(PC, "pc").then(() => guest(PH, "ph")), offers()]);
await br.close();
end();
