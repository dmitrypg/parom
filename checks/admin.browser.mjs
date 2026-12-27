import { client, staff, rq, day, deps, sql, id, newIp, PW, W, ok, end, today } from "./lib.mjs";
import { PC, PH, br, clean, login, must, noScroll, page, step } from "./browser.mjs";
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
    await step("лимиты: билеты на почту", p, async () => {
        const saved = () => sql("select tickets_per_departure || '/' || tickets_per_email from settings");
        must(saved() === "2/8", saved());
        await nav("Лимиты");
        const save = async (n) => {
            await p.locator("[name=trip]").fill(n);
            await p.getByRole("button", { name: "Сохранить лимиты" }).click();
            for (let i = 0; i < 20 && saved() !== n + "/8"; i++) await p.waitForTimeout(150);
            must(saved() === n + "/8", saved());
        };
        await save("3");
        await save("2");
    });
    await step("создание серии рейсов", p, async () => {
        await dates(day(25));
        await nav("Создание рейсов");
        await p.locator("[name=times]").fill("21:30");
        await p.getByRole("button", { name: "Предпросмотр" }).click();
        await p.getByText("Пересечений нет").waitFor();
        await p.getByRole("button", { name: "Опубликовать" }).click();
        await p.locator("tr", { hasText: "21:30" }).locator("input[type=checkbox]").waitFor();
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
    const sections = "departure vehicle schedule-template limit-rule schedule-slot transport-type direction boarding-point user qr";
    for (const n of sections.split(" "))
        await step("EasyAdmin: " + n, p, async () => {
            const r = await p.goto(W + "/admin/easyadmin/" + n);
            must(r.status() === 200, r.status());
            await p.locator("h1").first().waitFor();
        });
    await step("EasyAdmin: посадка по коду", p, async () => {
        newIp();
        const b = (await rq("POST", "/tickets", { departureId: D[1].id, passengers: 2 }, T, id())).b;
        const back = today(D[1].id);
        await p.getByRole("button", { name: "Проверить билет" }).click();
        const d = p.locator("dialog");
        await d.getByLabel("Код из билета").fill(b.token);
        await d.getByRole("button", { name: "Проверить билет" }).click();
        await d.getByText("Билет действителен").waitFor();
        await d.getByRole("button", { name: "Подтвердить посадку" }).click();
        await d.getByText("Посадка подтверждена").waitFor();
        back();
        must(sql(`select status from ticket where number='${b.number}'`) === "used", "не погашен");
    });
    await step("EasyAdmin: перенос билета", p, async () => {
        newIp();
        const b = (await rq("POST", "/tickets", { departureId: D[1].id, passengers: 1 }, T, id())).b;
        const d = p.locator("dialog");
        await d.getByRole("button", { name: "Следующий билет" }).click();
        await d.getByLabel("Код из билета").fill(b.token);
        await d.getByRole("button", { name: "Проверить билет" }).click();
        await d.getByRole("button", { name: "Перенести на другой рейс" }).click();
        await d.locator(".times button:enabled").first().click();
        await d.getByRole("button", { name: /Перенести на / }).click();
        await d.locator(".pass svg").waitFor();
        must(sql(`select status from ticket where number='${b.number}'`) === "replaced", "не перенесён");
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
