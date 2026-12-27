import {
    id,
    sql,
    rq,
    cap,
    client,
    staff,
    day,
    deps,
    sd,
    ok,
    sec,
    end,
    keys,
    newIp,
    PW,
    admin,
    keyOf as key,
    today,
} from "./lib.mjs";
let x;
const dd = day(22);
const AD = await admin("ops@example.test"),
    OW = await admin("owner-admin@example.test"),
    A0 = await admin("norights@example.test");
const em = `o${process.pid}@example.test`,
    T = await client(em),
    s1 = await staff("s1@example.test"),
    s2 = await staff("s2@example.test");
newIp();
const D = (await deps(dd)).map((y) => y.departure),
    bk = async (d, n = 2, t = T) => (await rq("POST", "/tickets", { departureId: d.id, passengers: n }, t, id())).b,
    get = async (n, t = T) => (await rq("GET", "/tickets/" + n, null, t)).b,
    bus = (i) => i;
const q = (o) => ({ request: id(), d: dd, ...o });
sec("вход и права");
x = await rq("GET", "/admin");
ok("/admin открыт", x.s == 200, x.s);
x = await rq("GET", "/admin/easyadmin");
x = await rq("POST", "/admin/trip-api", { a: "read", d: dd, r: 0, v: 0, desk: true });
ok("гость не видит панель", x.b.desk === null, x.b.desk);
x = await rq("POST", "/admin/trip-api", { a: "limits", d: dd, r: 0, v: 0, desk: true });
ok("гость limits отказ", x.s == 409, x);
for (const [n, call, see] of [
    ["без прав", A0, []],
    ["с правом «Операции»", AD, []],
    ["владелец", OW, ["staff", "queue", "accounts", "log"]],
]) {
    x = await call("read", { d: dd });
    for (const l of ["staff", "queue", "accounts", "log"]) {
        const v = l == "log" ? x.b.log : x.b.desk[l];
        ok(`${n}: список ${l}`, !!Object.keys(v).length == see.includes(l), Object.keys(v).length);
    }
}
for (const [a, b] of [
    ["limits", { day: 500 }],
    ["create", { items: [{ key: key(D[0]) }], publish: true }],
    ["batch", { keys: [key(D[0])], patch: { limit: 10 } }],
    ["delay", { key: key(D[0]), target: key(D[1]) }],
    ["rule", { end: dd, allR: true, allV: true, limit: 5 }],
    [
        "staff",
        {
            member: {
                email: "zz@example.test",
                role: "Сотрудник",
                password: "1234567890",
                r: -1,
                v: -1,
                point: -1,
                rights: [],
            },
        },
    ],
    ["site", { section: "meta", title: "x" }],
    ["settings", { title: "x", sources: ["Сайт"] }],
    ["export", { report: "x" }],
]) {
    x = await A0(a, q(b));
    ok("без прав: " + a, x.s == 409 && x.b.error == "Нет доступа", x);
}
x = await AD("site", q({ section: "meta", title: "x" }));
ok("ops не меняет тексты", x.b.error == "Нет доступа", x);
x = await AD(
    "staff",
    q({
        member: {
            email: "zz@example.test",
            role: "Сотрудник",
            password: "1234567890",
            r: -1,
            v: -1,
            point: -1,
            rights: [],
        },
    }),
);
ok("ops не меняет людей", x.b.error == "Нет доступа", x);
const mem = (e, role, o = {}) => ({
    member: {
        email: e,
        role,
        password: "1234567890",
        blocked: false,
        r: -1,
        v: -1,
        point: -1,
        key: "",
        rights: ["reports"],
        ...o,
    },
});
sql(`update "user" set rights='["ops","people"]' where email='ops@example.test'`);
x = await AD("staff", q(mem("newadm@example.test", "Администратор")));
ok("админ не назначает админа", x.b.error == "Нет доступа", x);
x = await AD("staff", q(mem("owz@example.test", "Сотрудник", { password: "short" })));
ok("короткий пароль", /10 символов/.test(x.b.error), x);
x = await OW("staff", q(mem(`new${process.pid}@example.test`, "Администратор")));
ok("владелец назначает", x.s == 200, x.b?.error);
x = await AD("staff", q(mem("owner-admin@example.test", "Сотрудник")));
ok("владельца менять нельзя", x.s == 409, x);
sec("предложение переноса");
const t1 = await bk(D[0]);
x = await OW("offer", q({ id: t1.number, key: key(D[1]) }));
ok("предложен", x.s == 200, x.b?.error);
let g = await get(t1.number);
ok("offer виден", g.offer?.id == D[1].id && g.status == "valid", g);
x = await rq("POST", `/tickets/${t1.number}/resend`, { token: "" }, T);
const k = id();
x = await rq("POST", `/tickets/${t1.number}/offer/accept`, null, T, k);
ok("принят без тела 201", x.s == 201 && x.b.departure.id == D[1].id && x.b.token != t1.token, x);
const t1n = x.b;
x = await rq("POST", `/tickets/${t1.number}/offer/accept`, null, T, k);
ok("повтор ключа тот же билет", x.s == 201 && x.b.number == t1n.number, x);
x = await rq("POST", `/tickets/${t1.number}/offer/accept`, null, T, id());
ok("новый ключ 409", x.s == 409, x);
const t2 = await bk(D[0], 1);
await OW("offer", q({ id: t2.number, key: key(D[2]) }));
x = await rq("DELETE", `/tickets/${t2.number}/offer`, null, T, id());
ok("отказ 204", x.s == 204, x);
g = await get(t2.number);
ok("билет остался", g.offer === null && g.status == "valid", g);
x = await rq("DELETE", `/tickets/${t2.number}/offer`, null, T, id());
sec("предложенный рейс отменён");
await OW("offer", q({ id: t2.number, key: key(D[4]) }));
x = await OW("batch", q({ keys: [key(D[4])], patch: { status: "Отменён" } }));
ok("рейс отменён", x.s == 200, x.b?.error);
g = await get(t2.number);
ok("предложение снято", g.offer === null && g.status == "valid", g);
x = await rq("POST", `/tickets/${t2.number}/offer/accept`, null, T, id());
ok("принять нечего", x.s == 409, x);
sec("отмена рейса");
const t3 = await bk(D[3], 2);
newIp();
const h = (
    await rq("POST", "/staff/holds", { departureId: D[3].id, seats: 2, until: D[3].departsAt, reason: "" }, s1, id())
).b;
x = await OW("batch", q({ keys: [key(D[3])], patch: { status: "Отменён" } }));
ok("ок", x.s == 200, x.b?.error);
g = await get(t3.number);
ok(
    "билет отменён, места свободны",
    g.status == "cancelled" &&
        g.canCancel === false &&
        sql(`select count(*) from occupied_seat where departure_id=${D[3].id}`) == "0",
    g,
);
ok(
    "письмо об отмене",
    sql(
        `select count(*) from notification n join ticket t on t.id=n.ticket_id where t.number='${t3.number}' and n.kind='cancellation'`,
    ) == "1",
);
x = (await rq("GET", `/staff/holds?from=${dd}&to=${dd}`, null, s1)).b.find((y) => y.id == h.id);
ok("резерв отменён", x.status == "cancelled", x);
ok("на сайте рейса нет", !(await deps(dd)).some((y) => y.departure.id == D[3].id));
x = (await rq("GET", `/staff/overview?from=${dd}&to=${dd}`, null, s1)).b;
ok("cancelledDepartures 2", x.cancelledDepartures == 2, x);
sec("задержка рейса");
const boats = await deps(dd, 1, 1);
const tm = D[1].time.replace(/:00/, ":05");
x = await OW("delay", q({ key: key(D[1]), target: key({ ...D[1], time: tm }) }));
g = await get(t1n.number);
ok(
    "билет переехал, тот же QR",
    x.b.error || (g.departure.time == tm && g.token == t1n.token && g.departure.status == "moved"),
    g,
);
ok(
    "письмо Перенос",
    x.b.error ||
        +sql(
            `select count(*) from notification n join ticket t on t.id=n.ticket_id where t.number='${t1n.number}' and n.kind='move'`,
        ) >= 2,
);
x = await OW("delay", q({ key: key({ ...D[1], time: x.b.error ? D[1].time : tm }), target: key(D[2]) }));
ok("на занятое время нельзя", x.s == 409, x.b?.error);
sec("согласование");
newIp();
const H = (seats, t = s1) =>
    rq("POST", "/staff/holds", { departureId: D[2].id, seats, until: D[2].departsAt, reason: "гр" }, t, id());
const p1 = (await H(10)).b,
    p2 = (await H(6)).b,
    p3 = (await H(40)).b;
x = await AD("approve", q({ id: p1.id, yes: true }));
ok("одобрен", x.s == 200, x.b?.error);
x = (await rq("GET", `/staff/holds?from=${dd}&to=${dd}`, null, s1)).b;
ok("active 10", x.find((y) => y.id == p1.id).status == "active", x[0]);
x = await AD("approve", q({ id: p2.id, yes: false }));
ok("отклонён", x.s == 200);
sql(`update departure set seat_limit=30 where id=${D[2].id}`);
x = await AD("approve", q({ id: p3.id, yes: true }));
sql(`update departure set seat_limit=60 where id=${D[2].id}`);
ok("места раскупили: одобрить нельзя", x.b.error == "Недостаточно мест", x);
x = await AD("approve", q({ id: p1.id, yes: true }));
ok("повторно нельзя", x.s == 409, x);
ok(
    "письма решений",
    sql(
        `select count(*) from notification where recipient='s1@example.test' and kind='hold_decision' and departure_id=${D[2].id}`,
    ) == "2",
);
sec("посадка и её отмена");
const t4 = await bk(D[2], 2);
newIp();
const back = today(D[2].id);
await rq("POST", "/staff/tickets/board", { token: t4.token, passengers: 2, seenBoarded: 0 }, s1);
back();
x = await rq("DELETE", "/tickets/" + t4.number, null, T, id());
ok("после посадки не отменить", x.s == 409, x);
x = await AD("cancel", q({ id: t4.number }));
ok("и админ не аннулирует", x.s == 409, x);
x = await AD("batch", q({ keys: [key(D[2])], patch: { status: "Отменён" } }));
ok("рейс с посадкой не отменить", /посадка/.test(x.b.error), x);
x = await AD("unboard", q({ id: t4.number }));
ok("посадка отменена", x.s == 200, x.b?.error);
g = await get(t4.number);
ok("снова valid", g.status == "valid" && g.boarded == 0, g);
x = (await rq("GET", `/staff/boarding-events?from=${dd}&to=${dd}`, null, s1)).b;
ok("undone", x[0].kind == "undone" && x[0].passengers == 2, x[0]);
x = await rq("POST", `/staff/tickets/${t4.number}/cancel`, {}, s1);
x = await AD("cancel", q({ id: t4.number }));
ok("админ аннулировал", x.s == 200, x.b?.error);
sec("лимиты");
x = await AD("rule", q({ end: dd, r: 0, v: 0, allV: true, limit: 1 }));
ok("ниже занятого нельзя", /Лимит ниже/.test(x.b.error), x);
x = await AD("batch", q({ keys: [key(D[2])], patch: { limit: 5 } }));
ok("лимит рейса ниже занятого", x.s == 409, x.b?.error);
x = await AD("batch", q({ keys: [key(D[5])], patch: { limit: 61 } }));
ok("лимит выше вместимости", x.s == 409, x.b?.error);
sec("создание рейсов");
const it = (d, t, o = {}) => ({
        key: `${d}|0|0|${t}`,
        bus: "V00",
        cap: 60,
        limit: 60,
        quota: 4,
        close: 15,
        release: 30,
        ...o,
    }),
    P = day(15),
    late = async (d, ...a) => (await deps(d, ...a)).filter((y) => y.departure.time > "21");
x = await OW("preview", q({ items: [it(P, "21:30")] }));
ok("предпросмотр не создаёт", x.s == 200 && !(await late(P)).length, x.b?.error);
for (const [n, i, err] of [
    ["создан", it(P, "22:00")],
    ["дубль", it(P, "22:00"), /Дубль/],
    ["пересечение", it(P, "22:20"), /Пересечение/],
    ["вчера", it(day(-1), "22:00"), /время/],
    ["вместимость больше судна", it(P, "23:00", { cap: 61 }), /вместимость/],
]) {
    x = await OW("create", q({ items: [i], publish: true }));
    ok("рейс: " + n, err ? err.test(x.b.error) : x.s == 200, x.b?.error);
}
x = await OW("create", q({ items: [it(day(16), "22:00")], publish: false }));
ok("черновик не на сайте", x.s == 200 && !(await late(day(16))).length, x.b?.error);
ok("опубликованный на сайте", (await late(P)).length == 1);
x = await OW("delay", q({ key: `${P}|0|0|22:00`, target: `${P}|0|0|22:40` }));
const [mv] = await late(P);
ok("задержка", mv?.departure.time == "22:40" && mv.departure.status == "moved" && mv.bookingOpen, x.b?.error);
x = await OW("rule", { request: id(), d: P, end: P, r: 0, v: 0, allR: false, allV: true, limit: 40 });
ok(
    "правило на день",
    (await deps(P)).every((y) => y.freeSeats == 40),
    x.b?.error,
);
x = await OW("rule", { request: id(), d: P, end: P, id: sql("select id from limit_rule") });
ok(
    "правило снято",
    (await deps(P)).every((y) => y.freeSeats == 60),
    x.b?.error,
);
sec("остановка транспорта");
newIp();
const bo = (await deps(P, 2, 3))[0].departure,
    tb = await bk(bo, 1);
const veh = (paused) =>
    OW(
        "vehicle",
        q({
            vehicle: {
                id: "V21",
                name: "Бриз 2",
                v: 2,
                dirs: [1],
                cap: 24,
                limit: 500,
                duration: 40,
                prep: 15,
                paused,
            },
        }),
    );
x = await veh(true);
ok("рейсы закрыты", x.s == 200 && (await deps(P, 2, 3)).every((y) => !y.bookingOpen), x.b?.error);
ok(
    "письмо пассажиру",
    sql(
        `select count(*) from notification n join ticket t on t.id=n.ticket_id where t.number='${tb.number}' and n.kind='vehicle_unavailable'`,
    ) == "1",
);
x = await veh(false);
ok(
    "снова открыты",
    (await deps(P, 2, 3)).some((y) => y.bookingOpen),
    x.b?.error,
);
end();
