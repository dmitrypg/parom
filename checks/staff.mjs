import { id, sql, rq, cap, consent, client, staff, day, deps, sd, ok, sec, end, keys, newIp, PW, today } from "./lib.mjs";
let x;
const dd = day(18),
    F = [
        "number",
        "token",
        "email",
        "departure",
        "passengers",
        "seats",
        "boarded",
        "absent",
        "status",
        "source",
        "issuer",
        "offer",
        "canCancel",
        "changeUntil",
        "canMarkAbsence",
        "boardingDay",
        "createdAt",
    ];
const s1 = await staff("s1@example.test"),
    s2 = await staff("s2@example.test"),
    s4 = await staff("s4@example.test");
newIp();
x = await rq("GET", "/tickets", null, s1);
ok("staff → клиентский раздел 401/403", [401, 403].includes(x.s), x);
x = await rq("GET", "/auth/session", null, s1);
sec("участки");
const all = await sd(s1, dd),
    mine0 = await sd(s2, dd),
    mine = mine0.filter((y) => y.freeSeats > 20),
    pt = await sd(s4, dd);
ok("s1 все", all.length == 38 || all.length > 20, all.length);
ok(
    "s2 только 1/1",
    mine.length && mine.every((y) => y.departure.direction.id == 1 && y.departure.transport.id == 1),
    mine.length,
);
ok(
    "s4 по точке 2/2",
    pt.length && pt.every((y) => y.departure.direction.id == 2 && y.departure.transport.id == 2),
    pt.length,
);
ok("чужое направление []", (await sd(s2, dd, "&directionId=2")).length === 0);
ok(
    "поля рейса",
    keys(all[0], [
        "departure",
        "vehicle",
        "capacity",
        "seatLimit",
        "freeSeats",
        "bookingOpen",
        "soldSeats",
        "heldSeats",
        "staffQuota",
        "closeMinutes",
        "releaseMinutes",
    ]) && keys(all[0].vehicle, ["code", "name", "paused"]),
    all[0],
);
for (const [q, s] of [
    [`from=${dd}&to=${day(4)}`, 409],
    [`from=${day(1)}&to=${day(33)}`, 409],
    [`from=${day(1)}&to=${day(32)}`, 200],
    ["from=zz&to=2026-12-26", 422],
    [`from=${dd}&to=${dd}&directionId=0`, 422],
    [`from=${dd}&to=${dd}&transportId=77`, 422],
    ["", 422],
])
    for (const p of ["departures", "overview", "tickets", "holds", "boarding-events"]) {
        x = await rq("GET", `/staff/${p}?${q}`, null, s1);
        ok(p + " " + q, x.s == s, x);
    }
sec("оформление");
newIp();
const A = mine[0].departure.id,
    A2 = mine[1].departure.id,
    O = all.find((y) => y.departure.direction.id == 2 && y.departure.transport.id == 1).departure.id,
    em = `c${process.pid}@example.test`;
const iss = (b, t = s1, k = id()) =>
    rq("POST", "/staff/tickets", { departureId: A, passengers: 2, source: "Касса", ...b }, t, k);
let k = id();
x = await iss({ email: em, consent: true }, s1, k);
const t = x.b;
ok(
    "оформлен",
    x.s == 201 &&
        keys(t, F) &&
        t.token &&
        t.issuer == "s1@example.test" &&
        t.source == "Касса" &&
        t.email == "c***@example.test" &&
        t.canCancel === false &&
        t.canMarkAbsence === false,
    x,
);
x = await iss({ email: em, consent: true }, s1, k);
ok("повтор тем же ключом", x.b.number == t.number, x);
ok("согласие 1 раз", sql(`select count(*) from consent where email='${em}' and employee_id is not null`) == "1");
x = await iss({});
const noMail = x.b;
ok("без почты", x.s == 201 && x.b.email === null && x.b.token, x);
for (const [n, b, s] of [
    ["нет согласия", { email: em }, 409],
    ["источник «Сайт»", { source: "Сайт" }, 409],
    ["чужой источник", { source: "zzz" }, 409],
    ["9 чел", { passengers: 9 }, 409],
    ["0 чел", { passengers: 0 }, 422],
    ["плохая почта", { email: "zz" }, 422],
    ["не тестовая почта", { email: "a@mail.ru", consent: true }, 409],
    ["нет рейса", { departureId: 0 }, 404],
    ["пустая почта", { email: "", consent: false, passengers: 1 }, 201],
]) {
    x = await iss(b);
    ok(n, x.s == s, x);
}
x = await iss({ departureId: O }, s2);
ok("чужой участок 403", x.s == 403, x);
newIp();
x = await rq("GET", `/staff/tickets?from=${dd}&to=${dd}`, null, s2);
ok(
    "список участка, token null",
    x.b.every((y) => y.token === null && y.departure.direction.id == 1) && x.b.some((y) => y.number == t.number),
    x.b.length,
);
ok("коллега скрыт", x.b.find((y) => y.number == t.number).issuer == "s***@example.test", x.b[0]);
ok("новые первыми", x.b[0].createdAt >= x.b.at(-1).createdAt);
x = await rq("GET", `/staff/tickets?from=${dd}&to=${dd}&email=${em.toUpperCase()}`, null, s1);
ok("поиск по почте", x.b.length == 1, x.b.length);
x = await rq("GET", `/staff/tickets?from=${dd}&to=${dd}&email=${em.slice(0, 3)}`, null, s1);
sec("лимит билетов на почту");
for (let i = 0; i < 2; i++) x = await iss({ email: em, consent: true, passengers: 1, departureId: A2 });
ok("2-й на рейс", x.s == 201, x);
x = await iss({ email: em, consent: true, passengers: 1, departureId: A2 });
ok("3-й на рейс 409", x.s == 409 && x.b.error == "Лимит билетов на этот рейс исчерпан", x);
x = await iss({ passengers: 1, departureId: A2 });
ok("без почты предела нет", x.s == 201, x);
sec("resend");
x = await rq("POST", `/staff/tickets/${t.number}/resend`, null, s1);
ok("204", x.s == 204, x);
x = await rq("POST", `/staff/tickets/${noMail.number}/resend`, null, s1);
ok("нет почты 409", x.s == 409 && x.b.error == "У билета нет почты", x);
x = await rq("POST", `/staff/tickets/${t.number}/resend`, null, s4);
ok("чужой участок", x.s >= 403, x);
x = await rq("POST", `/staff/tickets/ZZZ/resend`, null, s1);
sec("QR");
const chk = (tk, w = s1) => rq("POST", "/staff/tickets/check", { token: tk }, w),
    brd = (tk, n, sb, w = s1) => rq("POST", "/staff/tickets/board", { token: tk, passengers: n, seenBoarded: sb }, w);
x = await iss({ passengers: 3 });
const g = x.b;
let back = today(A);
x = await chk(g.token);
ok("check", x.s == 200 && keys(x.b, F) && x.b.status == "valid", x);
x = await chk(g.token, s4);
ok("чужой участок: не найден", x.s == 409 && x.b.error == "Билет не найден", x);
x = await chk(id());
ok("нет кода", x.s == 409 && x.b.error == "Билет не найден", x);
x = await chk(g.number);
ok("по номеру нельзя", x.s == 409, x);
x = await chk("");
ok("пусто 422", x.s == 422, x);
x = await chk("x".repeat(37));
ok("длинный 422", x.s == 422, x);
x = await brd(g.token, 4, 0);
ok("больше группы", x.s == 409, x);
x = await brd(g.token, 0, 0);
ok("0 → 422", x.s == 422, x);
x = await brd(g.token, 1, 0, s4);
ok("посадка чужого", x.s == 409 && x.b.error == "Билет не найден", x);
const two = await Promise.all([brd(g.token, 2, 0), brd(g.token, 2, 0, s2)]);
ok(
    "двойной скан: один",
    two
        .map((y) => y.s)
        .sort()
        .join() == "200,409",
    two.map((y) => [y.s, y.b.error]),
);
x = await chk(g.token);
ok("частично", x.b.status == "partly_used" && x.b.boarded == 2, x);
x = await brd(g.token, 1, 2);
ok("все", x.b.status == "used" && x.b.boarded == 3, x);
x = await chk(g.token);
ok("used проверяется 200", x.s == 200 && x.b.status == "used", x);
x = await brd(g.token, 1, 3);
ok("ещё раз", x.s == 409, x);
back();
x = await rq("POST", `/staff/tickets/${g.number}/move`, { departureId: A2 }, s1, id());
ok("погашенный не переносим", x.s == 409, x);
x = await rq("GET", `/staff/boarding-events?from=${dd}&to=${dd}`, null, s2);
const ev = x.b.filter((y) => y.ticketNumber == g.number);
ok(
    "события",
    ev.length == 2 &&
        keys(ev[0], ["id", "kind", "ticketNumber", "departureId", "passengers", "employee", "createdAt"]) &&
        ev[0].passengers == 1 &&
        ev[0].id > ev[1].id,
    ev,
);
sec("перенос");
newIp();
x = await rq("POST", `/staff/tickets/${noMail.number}/move`, { departureId: O }, s1, id());
ok("направление", x.s == 409 && x.b.error == "При переносе направление не меняется", x);
const cat = all.find((y) => y.departure.direction.id == 1 && y.departure.transport.id == 3).departure.id;
x = await rq("POST", `/staff/tickets/${noMail.number}/move`, { departureId: cat }, s2, id());
ok("на чужой участок 403", x.s == 403, x);
x = await rq("POST", `/staff/tickets/${noMail.number}/move`, { departureId: cat }, s1, id());
ok("другой транспорт 201", x.s == 201 && x.b.token != noMail.token, x);
x = await chk(noMail.token);
ok("старый QR", x.b.error == "Билет заменён, у пассажира есть новый", x);
sql(`update departure set close_minutes=100000 where id=${A2}`);
const tk2 = JSON.parse(
    sql(`select to_json(array_agg(number)) from ticket where departure_id=${A2} and status='valid'`),
);
x = await rq("POST", `/staff/tickets/${tk2[0]}/move`, { departureId: A }, s1, id());
ok("после закрытия брони можно", x.s == 201, x);
x = await iss({ departureId: A2 });
ok("оформить на закрытый нельзя", x.s == 409, x);
sec("неявка");
newIp();
const N = mine[3].departure.id;
const n1 = (await iss({ departureId: N, passengers: 3, email: `n${process.pid}@example.test`, consent: true })).b,
    n2 = (await iss({ departureId: N, passengers: 1 })).b;
back = today(N);
await brd(n1.token, 2, 0);
back();
const ab = (n, sb, w = s1, key = id()) => rq("POST", `/staff/tickets/${n}/absence`, { seenBoarded: sb }, w, key);
x = await ab(n2.number, 0);
ok("рано 409", x.s == 409 && /120 мин/.test(x.b.error), x);
sql(`update departure set departs_at=(now() at time zone 'utc')-interval '119 minutes' where id=${N}`);
x = await ab(n2.number, 0);
ok("119 мин рано", x.s == 409, x);
x = (await rq("GET", `/staff/tickets?from=${dd}&to=${dd}`, null, s1)).b.find((y) => y.number == n2.number);
ok("кнопки нет", x.canMarkAbsence === false && x.changeUntil === null, x);
sql(`update departure set departs_at=(now() at time zone 'utc')-interval '121 minutes' where id=${N}`);
x = (await rq("GET", `/staff/tickets?from=${dd}&to=${dd}`, null, s1)).b.find((y) => y.number == n2.number);
ok("кнопка есть", x.canMarkAbsence === true, x);
x = await ab(n1.number, 0);
ok("чужие числа", x.s == 409 && x.b.error == "Проверьте остаток билета", x);
x = await ab(n1.number, 2, s4);
ok("чужой участок", x.s == 409, x);
const kk = id();
x = await ab(n1.number, 2, s1, kk);
ok("204", x.s == 204, x);
x = await ab(n1.number, 2, s1, kk);
ok("повтор ключа 204", x.s == 204, x);
x = await ab(n1.number, 2);
ok("второй раз 409", x.s == 409, x);
x = await ab(n2.number, 0);
ok("n2 204", x.s == 204, x);
const L = (await rq("GET", `/staff/tickets?from=${dd}&to=${dd}`, null, s1)).b;
const a = L.find((y) => y.number == n1.number),
    b = L.find((y) => y.number == n2.number);
ok("2 из 3 → used,2,absent1", a.status == "used" && a.passengers == 2 && a.absent == 1 && a.seats.length == 2, a);
ok("no_show", b.status == "no_show" && b.absent == 1 && b.passengers == 0, b);
ok("место свободно", sql(`select count(*) from occupied_seat where departure_id=${N}`) == "2");
x = await chk(n2.token);
ok("QR неявки", x.b.error == "Отмечена неявка, места освобождены", x);
const last = (await iss({ departureId: A, passengers: 1 })).b;
back = today(A);
x = await brd(last.token, 1, 0);
back();
const ov = (await rq("GET", `/staff/overview?from=${dd}&to=${dd}`, null, s1)).b,
    ds = await sd(s1, dd),
    ts = (await rq("GET", `/staff/tickets?from=${dd}&to=${dd}`, null, s1)).b,
    live = ts.filter((y) => ["valid", "partly_used", "used"].includes(y.status));
ok(
    "обзор сходится",
    keys(ov, [
        "capacity",
        "tickets",
        "soldSeats",
        "heldSeats",
        "boarded",
        "absent",
        "cancelledDepartures",
        "pendingHolds",
    ]) &&
        ov.tickets == live.length &&
        ov.soldSeats == live.reduce((q, y) => q + y.passengers, 0) &&
        ov.boarded == live.reduce((q, y) => q + y.boarded, 0) &&
        ov.absent == ts.reduce((q, y) => q + y.absent, 0) &&
        ov.capacity == ds.reduce((q, y) => q + y.capacity, 0),
    { ov, l: live.length },
);
sec("блокировка сотрудника");
sql(`update "user" set blocked=true where email='s4@example.test'`);
x = await rq("GET", `/staff/departures?from=${dd}&to=${dd}`, null, s4);
ok("сразу 401", x.s == 401, x);
sql(`update "user" set blocked=false where email='s4@example.test'`);
sql(`update departure set departs_at=(service_date+departure_time)-interval '3 hours' where id=${N}`);
end();
