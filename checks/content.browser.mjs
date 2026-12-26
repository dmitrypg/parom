import { admin, day, deps, client, end, id, newIp, ok, rq, sec, sql, W } from "./lib.mjs";
import { PC, PH, br, clean, login, must, noScroll, page, step } from "./browser.mjs";
const OW = await admin("owner-content@example.test"),
    A0 = await admin("ops@example.test");
const read = async () => (await OW("read")).b.desk,
    content = async () => (await rq("GET", "/content")).b,
    site = async () => (await rq("GET", "/site")).b,
    save = (section, x) => OW("site", { section, ...(Array.isArray(x) ? { rows: x } : x) }),
    at = (ms) => new Date(Date.now() + ms).toISOString().slice(0, 19) + "+00:00";
let x, c;
const before = (await read()).site;
const contact = (o) => ({
    type: "phone",
    title: "Касса",
    value: "+7 (900) 000-00-01",
    hours: "",
    header: true,
    footer: false,
    enabled: true,
    ...o,
});

sec("права");
for (const [a, data] of [
    ["site", { section: "meta", title: "Чужой", description: "" }],
    ["content", { point: Array(9).fill("") }],
    ["doc", { index: 0, name: "Чужой", url: "" }],
    ["settings", { title: "Чужой", sources: ["Касса"] }],
    ["messages", { messages: {} }],
]) {
    x = await A0(a, data);
    ok(`${a}: без права «Настройки» отказ`, x.s === 409 && /доступ/i.test(x.b?.error), x);
}
x = await rq("POST", "/content", {});
ok("в API нет записи", x.s === 405 && x.b?.error, x);

sec("контакты");
x = await save("contacts", [
    contact({ title: "Скрытый", enabled: false }),
    contact({ title: "Почта", type: "email", value: "help@example.test", hours: "Круглосуточно", footer: true }),
    contact({ hours: "08:00–20:00" }),
    contact({ title: "TG", type: "telegram", value: "@proliv_test" }),
    contact({ title: "MAX", type: "max", value: "https://max.ru/proliv" }),
    contact({ title: "Адрес", type: "address", value: "Порт, 1", header: false, footer: true }),
]);
ok("сохранены", x.s === 200, x);
c = await content();
ok("порядок и скрытый", c.contacts.map((y) => y.title).join() === "Почта,Касса,TG,MAX,Адрес", c.contacts);
ok(
    "ссылки",
    c.contacts.map((y) => y.url).join() ===
        "mailto:help@example.test,tel:+79000000001,https://t.me/proliv_test,https://max.ru/proliv,",
    c.contacts.map((y) => y.url),
);
ok("места", c.contacts[0].places.join() === "header,footer" && c.contacts[4].places.join() === "footer", c.contacts);
ok("часы null", c.contacts[2].hours === null && c.contacts[0].hours === "Круглосуточно", c.contacts);
x = await site();
ok("/site: первый телефон", x.phone === "+7 (900) 000-00-01" && x.hours === "08:00–20:00", [x.phone, x.hours]);
const saved = (await read()).site.contacts;
x = await save("contacts", [...saved].reverse());
ok("номера записей прежние", (await read()).site.contacts.map((y) => y.id).join() === saved.map((y) => y.id).reverse().join());
for (const [name, row, text] of [
    ["телефон", { value: "abc" }, /телефон/],
    ["почта", { type: "email", value: "abc" }, /почту/],
    ["Telegram", { type: "telegram", value: "a b" }, /Telegram/],
    ["вид", { type: "fax" }, /вид контакта/],
    ["место", { header: false }, /где показывать/],
    ["пустое значение", { value: "" }, /контакт/i],
]) {
    x = await save("contacts", [contact(row)]);
    ok("ошибка: " + name, x.s === 409 && text.test(x.b.error), x.b);
}
ok("после ошибок список прежний", (await content()).contacts.length === 5);

sec("шаги, вопросы, блоки, описание");
await save("steps", [
    { text: "Второй", icon: "scan", enabled: true },
    { text: "Скрытый", icon: "clock", enabled: false },
    { text: "Первый", icon: "ticket", enabled: true },
]);
c = await content();
ok("шаги", c.steps.map((y) => y.text + y.icon).join() === "Второйscan,Первыйticket", c.steps);
ok("/site: шаги", (await site()).steps.join() === "Второй,Первый");
x = await save("steps", [{ text: "Шаг", icon: "rocket", enabled: true }]);
ok("неизвестная иконка", x.s === 409, x.b);
x = await save("steps", Array(51).fill({ text: "Шаг", icon: "scan", enabled: true }));
ok("не больше 50", x.s === 409 && /50/.test(x.b.error), x.b);
await save("faq", [
    { question: "Скрытый?", answer: "Да", enabled: false },
    { question: "Можно ли <b>с собакой</b>?", answer: "Можно", enabled: true },
]);
c = await content();
ok("вопросы", c.faq.length === 1 && c.faq[0].answer === "Можно", c.faq);
x = await save("faq", [{ question: "Без ответа?", answer: "", enabled: true }]);
ok("вопрос без ответа", x.s === 409, x.b);
await save("blocks", before.blocks.map((y) => ({ ...y, enabled: false })));
ok("все блоки выключены: пустой объект", JSON.stringify((await content()).blocks) === "{}", (await content()).blocks);
await save("blocks", before.blocks.map((y) => ({ ...y, title: y.place === "hero" ? "Заголовок из панели" : y.title, enabled: y.place !== "boarding" })));
c = await content();
ok("блоки", c.blocks.hero.title === "Заголовок из панели" && !("boarding" in c.blocks), c.blocks);
await save("meta", { title: "Вкладка из панели", description: "Описание из панели" });
c = await content();
ok("название и описание", c.meta.title === "Вкладка из панели" && c.meta.description === "Описание из панели", c.meta);
x = await (await fetch(W + "/")).text();
ok("они же в странице", /<title>Вкладка из панели/.test(x) && x.includes("Описание из панели"), x.slice(0, 400));
x = await save("nothing", { rows: [] });
ok("неизвестный раздел", x.s === 409, x.b);

sec("объявления");
const line = (text, startsAt, endsAt, enabled = true) => ({ text, startsAt, endsAt, enabled });
x = await save("announcements", [
    line("идёт", at(-6e4), at(36e5)),
    line("без срока", null, null),
    line("будущее", at(36e5), null),
    line("прошлое", null, at(-6e4)),
    line("выключено", null, null, false),
]);
c = await content();
ok("только в срок", c.announcements.map((y) => y.text).sort().join() === "без срока,идёт", c.announcements);
ok("срок в UTC", /\+00:00$/.test(c.announcements.find((y) => y.text === "идёт").endsAt), c.announcements);
x = await save("announcements", [line("наоборот", at(36e5), at(6e4))]);
ok("конец раньше начала", x.s === 409, x.b);

sec("точка посадки, документы, билет, темы");
const point = ["Причал 7", "Порт, 7", "От вокзала пешком", "Стоянка", "Круглосуточно", "200 м", "Через КПП", "", ""];
x = await OW("content", { point });
ok("точка сохранена", x.s === 200, x);
x = (await site()).boardingPoints.find((y) => y.directionId === 1 && y.transportId === 1) ?? (await site()).boardingPoints[0];
ok("точка на сайте", JSON.stringify(x).includes("Причал 7") && JSON.stringify(x).includes("Через КПП"), x);
x = await OW("content", { point: point.with(7, "javascript:alert(1)") });
ok("опасная ссылка на фото", x.s === 409 && /https/.test(x.b.error), x.b);
const doc = (await site()).documents[0],
    pdf = (y) => "data:application/pdf;base64," + Buffer.from(y).toString("base64");
x = await OW("doc", { index: 0, name: doc.name, url: pdf("%PDF-1.4 новая редакция") });
c = (await site()).documents[0];
ok("новая версия документа", x.s === 200 && c.version === doc.version + 1 && c.url !== doc.url, [x.b?.error, c]);
x = await fetch(W + c.url);
ok("файл открывается", x.status === 200 && (await x.text()).includes("новая редакция"), x.status);
for (const [name, url] of [
    ["не PDF", pdf("<html>")],
    ["больше 240 КБ", pdf("%PDF" + "x".repeat(240001))],
]) {
    x = await OW("doc", { index: 0, name: doc.name, url });
    ok(name, x.s === 409, x.b);
}
const T = await client(`content${process.pid}@example.test`);
x = await OW("settings", { title: "Билет из панели", sources: ["Касса", "Агент"] });
ok("настройки билета", x.s === 200 && (await site()).ticketTitle === "Билет из панели", x.b?.error);
newIp();
c = (await deps(day(11))).find((y) => y.freeSeats > 3);
x = await rq("POST", "/tickets", { departureId: c.departure.id, passengers: 1 }, T, id());
ok("бронь с сайта без «Сайт» в списке источников", x.s === 201 && x.b.source === "Сайт", x.b);
const subjects = { ...(await read()).messages },
    kind = Object.keys(subjects)[0];
x = await OW("messages", { messages: { ...subjects, [kind]: "Тема из панели" } });
ok("тема письма", x.s === 200 && (await read()).messages[kind] === "Тема из панели", x.b?.error);
x = await OW("messages", { messages: { ...subjects, [kind]: "" } });
ok("пустая тема", x.s === 409, x.b);
x = sql("select count(distinct action) from audit_log where actor='owner-content@example.test' and action in (select action from audit_log order by id desc limit 60)");
ok("правки в журнале", +x >= 5, x);

sec("экран");
{
    const p = await page(PC);
    await step("вход в панель", p, async () => {
        await login(p, "owner-content@example.test");
        await p.locator(".rail button", { hasText: "Управление сайтом" }).click();
        await p.getByText("Вопросы и ответы").first().waitFor();
    });
    const panel = (title) => p.locator(".area section.panel", { has: p.getByRole("heading", { name: title, exact: true }) });
    const press = async (title, button = "Сохранить") => {
        const done = p.waitForResponse((r) => r.url().endsWith("/trip-api"));
        await panel(title).getByRole("button", { name: button }).last().click();
        const r = await done;
        must(r.status() === 200, title + ": " + (await r.text()).slice(0, 200));
    };
    await step("вопрос: добавить", p, async () => {
        const q = panel("Вопросы и ответы");
        await q.getByRole("button", { name: "Добавить" }).click();
        await q.getByLabel("Вопрос").last().fill("Есть ли скидки?");
        await q.getByLabel("Ответ").last().fill("Нет");
        await press("Вопросы и ответы");
        must((await content()).faq.at(-1).question === "Есть ли скидки?", "вопроса нет");
    });
    await step("контакт: поднять выше и удалить", p, async () => {
        const q = panel("Контакты"),
            first = async () => (await content()).contacts.map((y) => y.title).join();
        const was = await first();
        await q.getByRole("button", { name: "Выше" }).first().click();
        await press("Контакты");
        must((await first()) !== was, "порядок прежний");
        await q.getByRole("button", { name: "Удалить" }).last().click();
        await press("Контакты");
        must((await read()).site.contacts.length === 5, "не удалён");
    });
    await step("объявление с окончанием", p, async () => {
        const q = panel("Объявления");
        await q.getByRole("button", { name: "Добавить" }).click();
        await q.getByLabel("Текст").last().fill("Шторм до вечера");
        await q.getByLabel("Показывать до").last().fill(day(1) + "T12:00");
        await press("Объявления");
        const y = (await content()).announcements.find((z) => z.text === "Шторм до вечера");
        must(y?.endsAt && Date.parse(y.endsAt) === new Date(day(1) + "T12:00").getTime(), JSON.stringify(y));
    });
    await step("заголовок главной", p, async () => {
        await panel("Заголовки и пояснения").getByLabel("Заголовок").first().fill("Из формы");
        await press("Заголовки и пояснения");
        must((await content()).blocks.hero.title === "Из формы", "нет");
    });
    await step("письма: вступление", p, async () => {
        await panel("Письма").getByLabel("Вступление").fill("Здравствуйте!");
        await press("Письма");
        must((await read()).site.mail.intro === "Здравствуйте!", "нет");
    });
    await step("посадка и парковка", p, async () => {
        await panel("Посадка и парковка").getByLabel("Адрес").fill("Порт, 8");
        await press("Посадка и парковка", "Сохранить информацию");
        must((await site()).boardingPoints.some((y) => JSON.stringify(y).includes("Порт, 8")), "нет");
    });
    await step("документ из файла", p, async () => {
        const v = (await site()).documents[1].version;
        await panel("Документы").locator("input[type=file]").nth(1).setInputFiles({ name: "p.pdf", mimeType: "application/pdf", buffer: Buffer.from("%PDF-1.4 x") });
        await p.waitForTimeout(1500);
        must((await site()).documents[1].version === v + 1, "версия прежняя");
    });
    clean(p, "управление сайтом");
    await p.context().close();
}
for (const [name, size] of [["компьютер", PC], ["телефон", PH]]) {
    const p = await page(size);
    await step("сайт показывает тексты: " + name, p, async () => {
        await p.goto(W + "/");
        await p.getByRole("heading", { name: "Из формы" }).waitFor();
        await p.locator(".times button:enabled").first().waitFor();
        must((await p.title()) === "Вкладка из панели", await p.title());
        const text = await p.locator("body").innerText();
        for (const y of ["Шторм до вечера", "Второй", "Есть ли скидки?", "Можно ли <b>с собакой</b>?", "help@example.test", "Порт, 8"])
            must(text.includes(y), "нет: " + y);
        must(!/Скрытый|Как добраться до точки/.test(text), "лишнее");
        await p.locator("details summary").last().click();
        must(await p.getByText("Нет", { exact: true }).isVisible(), "ответ не открылся");
        await noScroll(p);
    });
    clean(p, "сайт, " + name);
    await p.context().close();
}
{
    const p = await page(PH);
    await step("объявление скрывается без обновления страницы", p, async () => {
        await p.clock.install();
        await p.goto(W + "/");
        await p.getByText("Шторм до вечера").waitFor();
        await p.clock.fastForward("48:00:00");
        await p.getByText("Шторм до вечера").waitFor({ state: "detached" });
    });
    await p.context().close();
}
{
    const p = await page(PH);
    p.expectErrors = true;
    await step("тексты не загрузились: бронь доступна", p, async () => {
        await p.route("**/api/v1/content", (r) => r.fulfill({ status: 500, body: "{}" }));
        await p.goto(W + "/");
        await p.locator(".times button:enabled").first().waitFor();
    });
    await step("незнакомый вид контакта и иконка", p, async () => {
        await p.unroute("**/api/v1/content");
        await p.route("**/api/v1/content", async (r) => {
            const y = await (await r.fetch()).json();
            y.contacts = [{ id: 1, type: "fax", title: "Факс", value: "123", url: null, hours: null, places: ["footer"] }];
            y.steps = [{ id: 1, text: "Шаг без иконки", icon: "rocket" }];
            await r.fulfill({ json: y });
        });
        await p.goto(W + "/");
        await p.locator("footer").getByText("123").waitFor();
        await p.getByText("Шаг без иконки").waitFor();
    });
    clean(p, "сбой текстов");
}
{
    sql("update transport_type set visible = false where id = 1");
    x = await rq("GET", "/transports?isVisible=true");
    ok("скрытый вид: фильтр", x.b.map((y) => y.id).join() === "2,3", x.b);
    x = await rq("GET", "/directions");
    ok("скрытый вид: нет в направлениях", x.b.every((y) => y.transports.every((z) => z.id !== 1)), x.b);
    x = await rq("GET", "/transports?isVisible=zzz");
    ok("isVisible: 422", x.s === 422, x);
    const p = await page(PH);
    await step("скрытый вид: нет на сайте", p, async () => {
        await p.goto(W + "/");
        await p.locator(".times button:enabled").first().waitFor();
        must((await p.locator(".transport button").allInnerTexts()).join() === "Электропоезд,Катер", "лишняя кнопка");
        must((await p.locator(".transport button[aria-pressed=true]").innerText()) === "Электропоезд", "выбран скрытый вид");
    });
    clean(p, "скрытый вид");
}
await br.close();
end();
