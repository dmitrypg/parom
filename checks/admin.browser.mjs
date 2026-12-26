import { client, staff, rq, day, deps, sql, id, newIp, PW, W, ok, end } from "./lib.mjs";
import { PC, PH, br, clean, must, noScroll, page, pic, step } from "./browser.mjs";
const names = [
    "Обзор",
    "Расписание",
    "Создание рейсов",
    "Транспортные средства",
    "Шаблоны расписания",
    "Лимиты",
    "Квоты и резерв",
    "Согласования",
    "Билеты и пассажиры",
    "Сотрудники",
    "Уведомления",
    "Управление сайтом",
    "Отчёты",
    "Журнал действий",
    "Системные настройки",
    "QR-контроль",
];
const login = async (p, email) => {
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
const T = await client(`ba${process.pid}@example.test`);
newIp();
const D = (await deps(day(14))).filter((y) => y.freeSeats > 5).map((y) => y.departure);
const t = (await rq("POST", "/tickets", { departureId: D[0].id, passengers: 2 }, T, id())).b;
{
    const p = await page(PC);
    const nav = async (n) => {
        await p.locator(".rail button", { hasText: n }).click();
        await p.locator(".area").waitFor();
    };
    await step("владелец: вход с кодом", p, () => login(p, "owner-panel@example.test"));
    for (const n of names)
        await step("вкладка " + n, p, async () => {
            await nav(n);
            await p.waitForTimeout(250);
            await noScroll(p);
        });
    const dates = async (d) => {
        await nav("Обзор");
        const f = p.locator(".filters input[type=date]");
        await f.nth(0).fill(d);
        await p.waitForTimeout(900);
        await p.locator(".area").waitFor();
    };
    await step("аннулировать билет", p, async () => {
        await dates(day(14));
        await nav("Билеты и пассажиры");
        const row = p.locator("tr", { hasText: t.number });
        await row.getByRole("button", { name: "Открыть" }).click();
        const d = p.locator("dialog");
        await d.getByRole("button", { name: "Аннулировать" }).click();
        await d.getByText("Аннулировать билет?").waitFor();
        await d.locator("button.danger").click();
        await p.getByText("отменён, места освобождены").waitFor();
        must(sql(`select status from ticket where number='${t.number}'`) == "cancelled", "не отменён");
    });
    await step("создание серии рейсов", p, async () => {
        await dates(day(25));
        await nav("Создание рейсов");
        await p.locator("[name=times]").fill("21:30");
        await p.getByRole("button", { name: "Предпросмотр" }).click();
        await p.getByText("Пересечений нет").waitFor();
        await p.getByRole("button", { name: "Опубликовать" }).click();
        await p.locator("tr", { hasText: "21:30" }).waitFor();
        must(
            sql(`select count(*) from departure where service_date='${day(25)}' and departure_time='21:30'`) == "1",
            "нет рейса",
        );
    });
    await step("задержка рейса", p, async () => {
        await nav("Расписание");
        await p.locator("tr", { hasText: "21:30" }).locator("input[type=checkbox]").check();
        await p.locator("[name=time]").fill("22:10");
        await p.getByRole("button", { name: "Перенести рейс" }).click();
        await p.waitForTimeout(1200);
        must(
            sql(`select status from departure where service_date='${day(25)}' and departure_time='22:10'`) == "moved",
            "нет: " + (await p.locator(".response").allInnerTexts()),
        );
    });
    await step("новый сотрудник, правка, вход", p, async () => {
        await nav("Сотрудники");
        const e = `bn${process.pid}@example.test`;
        await p.locator("[name=email]").fill(e);
        await p.locator("[name=password]").fill(PW);
        await p.getByRole("button", { name: /Сохранить и отозвать/ }).click();
        await p.getByText("Назначения сохранены").waitFor();
        must(await staff(e), "не вошёл");
    });
    await step("тексты сайта", p, async () => {
        await nav("Управление сайтом");
        await p.getByText("Документы").first().waitFor();
    });
    clean(p, "панель");
    await p.context().close();
}
{
    const p = await page(PH);
    await step("админ без прав: меню", p, async () => {
        await login(p, "norights@example.test");
        await p.locator(".hamb").click();
        const m = await p.locator(".rail button").allInnerTexts();
        const got = m.map((x) => x.trim()).join();
        must(got === "Обзор,Расписание,Квоты и резерв,Билеты и пассажиры,QR-контроль,Выйти", got);
    });
    await p.context().close();
}
{
    const p = await page(PC);
    await step("EasyAdmin: гость", p, async () => {
        await p.goto(W + "/admin/easyadmin");
        await p.waitForTimeout(1200);
        must(p.url().includes("/admin?easyadmin=1"), p.url());
    });
    await step("EasyAdmin: владелец", p, async () => {
        await login(p, "owner-easy@example.test");
        const r = await p.goto(W + "/admin/easyadmin");
        await p.waitForTimeout(800);
        must(r.status() === 200 && (await p.getByText("Панель управления").count()), "нет страницы");
    });
    await step("EasyAdmin: после выхода", p, async () => {
        await p.goto(W + "/admin");
        await p.getByRole("button", { name: "Выйти" }).first().click();
        await p.waitForTimeout(900);
        await p.goto(W + "/admin/easyadmin");
        await p.waitForTimeout(900);
        must(p.url().includes("/admin?easyadmin=1"), p.url());
    });
    clean(p, "EasyAdmin");
}
await br.close();
end();
