import { id, sql, rq, cap, consent, client, staff, day, deps, ok, sec, end, keys, newIp, PW } from "./lib.mjs";
let x;
sec("гость: справочники");
x = await rq("GET", "/directions");
ok("directions", x.s == 200 && x.b.length == 2, x);
for (const d of x.b) {
    ok("dir fields", keys(d, ["id", "name", "from", "to", "transports"]), d);
    ok("3 transports", d.transports.length == 3);
    for (const t of d.transports) {
        ok("tr fields", keys(t, ["id", "name", "slug", "icon", "boardingPoint", "arrival"]), t);
        ok(
            "bp fields",
            keys(t.boardingPoint, [
                "id",
                "name",
                "address",
                "directions",
                "entrance",
                "parking",
                "parkingHours",
                "distance",
                "photo",
                "parkingPhoto",
            ]),
            t.boardingPoint,
        );
        ok("arrival", keys(t.arrival, ["name", "address"]), t.arrival);
        const back = x.b.find((y) => y.from == d.to).transports.find((z) => z.id == t.id).boardingPoint;
        ok("arrival = reverse point", back.name == t.arrival.name && back.address == t.arrival.address);
    }
}
x = await rq("GET", "/transports");
ok(
    "transports",
    JSON.stringify(x.b) ==
        JSON.stringify([
            { id: 1, name: "Паром", slug: "parom", icon: "/transport_type/parom.svg", isVisible: true },
            { id: 2, name: "Электропоезд", slug: "elektropoezd", icon: "/transport_type/elektropoezd.svg", isVisible: true },
            { id: 3, name: "Катер", slug: "kater", icon: "/transport_type/kater.svg", isVisible: true },
        ]),
    x.b,
);
x = await rq("GET", "/site");
x = await rq("GET", `/departures?date=${day(2)}&directionId=1&transportId=1`);
ok("departures", x.s == 200 && x.b.length == 6, x.b?.length);
ok(
    "dep fields",
    keys(x.b[0], ["departure", "seatLimit", "freeSeats", "bookingOpen"]) &&
        keys(x.b[0].departure, ["id", "date", "time", "departsAt", "direction", "transport", "status"]),
    x.b[0],
);
ok(
    "departsAt UTC",
    new Date(x.b[0].departure.departsAt).getTime() ==
        new Date(day(2) + "T" + x.b[0].departure.time + ":00+03:00").getTime() &&
        x.b[0].departure.departsAt.endsWith("+00:00"),
    x.b[0],
);
x = await rq("GET", `/departures?date=${day(2)}`);
ok(
    "sorted all",
    x.b.every((y, i, a) => !i || a[i - 1].departure.time <= y.departure.time) && x.b.length > 20,
    x.b.length,
);
x = await rq("GET", "/departures?date=2028-01-01");
ok("empty []", x.s == 200 && Array.isArray(x.b) && !x.b.length, x);
for (const [q, f] of [
    ["date=2026-13-01", "date"],
    ["date=abc", "date"],
    ["date=" + day(1) + "&directionId=0", "directionId"],
    ["date=" + day(1) + "&directionId=9", "directionId"],
    ["date=" + day(1) + "&transportId=0", "transportId"],
    ["", "date"],
    ["date=" + day(1) + "&directionId=x", "directionId"],
    ["date=" + day(1) + "&directionId=99999999999999", null],
    ["date=" + day(1) + "&transportId=40000", null],
]) {
    x = await rq("GET", "/departures?" + q);
    ok("422 " + q, x.s == 422 && (!f || x.b.violations[f]), x);
}
sec("гость: закрытое");
const g = id();
for (const [m, p] of [
    ["GET", "/tickets"],
    ["POST", "/tickets"],
    ["GET", "/tickets/AAA"],
    ["DELETE", "/tickets/AAA"],
    ["POST", "/tickets/AAA/move"],
    ["POST", "/tickets/AAA/offer/accept"],
    ["DELETE", "/tickets/AAA/offer"],
    ["GET", "/auth/session"],
    ["DELETE", "/auth/session"],
    ["GET", "/staff/overview?from=2026-12-26&to=2026-12-26"],
    ["GET", "/staff/tickets?from=2026-12-26&to=2026-12-26"],
    ["POST", "/staff/tickets"],
    ["GET", "/staff/holds?from=2026-12-26&to=2026-12-26"],
    ["POST", "/staff/holds"],
    ["DELETE", "/staff/holds/" + g],
    ["GET", "/staff/boarding-events?from=2026-12-26&to=2026-12-26"],
    ["POST", "/staff/exports"],
    ["POST", "/staff/tickets/check"],
    ["POST", "/staff/tickets/board"],
    ["GET", "/staff/departures?from=2026-12-26&to=2026-12-26"],
]) {
    x = await rq(m, p, m == "POST" ? {} : null);
    ok("401 guest " + m + p, x.s == 401 && x.b?.error && "violations" in x.b, x);
}
x = await rq("GET", "/nothing");
x = await rq("POST", "/captcha", "{bad");
ok("bad json 400", x.s == 400, x);
x = await rq("POST", "/captcha", { purpose: "zzz" });
ok("bad purpose 422", x.s == 422, x);
sec("вход клиента");
newIp();
const em = `p${process.pid}@example.test`;
x = await rq("POST", "/captcha", { purpose: "code" });
ok(
    "captcha fields",
    x.s == 201 &&
        keys(x.b, ["id", "image", "clientKey"]) &&
        x.b.clientKey === null &&
        x.b.image.startsWith("data:image"),
    x,
);
const c0 = await cap("code");
x = await rq("POST", "/auth/code", { email: em, captcha: { ...c0, answer: "0000" }, consent: await consent() });
ok("wrong captcha 409", x.s == 409, x);
x = await rq("POST", "/auth/code", { email: em, captcha: c0, consent: await consent() });
ok("captcha one try", x.s == 409, x);
x = await rq("POST", "/auth/code", { email: em, captcha: await cap("password"), consent: await consent() });
ok("captcha other purpose", x.s == 409, x);
x = await rq("POST", "/auth/code", { email: em, captcha: await cap("code") });
ok("no consent 409", x.s == 409, x);
x = await rq("POST", "/auth/code", {
    email: em,
    captcha: await cap("code"),
    consent: { ...(await consent()), termsVersion: 99 },
});
ok("old docs 409", x.s == 409, x);
x = await rq("POST", "/auth/code", { email: "bad", captcha: await cap("code") });
ok("bad email 422", x.s == 422 && x.b.violations.email, x);
newIp();
x = await rq("POST", "/auth/code", { email: em, captcha: await cap("code"), consent: await consent() });
const code = x.b.code;
ok("code sent", x.s == 200 && code?.length == 6, x);
x = await rq("POST", "/auth/code", { email: em, captcha: await cap("code"), consent: await consent() });
ok("15 s pause", x.s == 409 && /15 секунд/.test(x.b.error), x);
newIp();
const wrong = code == "111111" ? "222222" : "111111";
for (let i = 0; i < 5; i++) {
    x = await rq("POST", "/auth/code/login", { email: em, code: wrong });
    ok("wrong code", x.s == 409, x);
}
x = await rq("POST", "/auth/code/login", { email: em, code });
ok("6-я попытка с верным кодом отклонена", x.s == 409, x);
sql(`update login_code set created_at=created_at-interval '20 seconds' where email='${em}'`);
newIp();
x = await rq("POST", "/auth/code", { email: em, captcha: await cap("code"), consent: await consent() });
let c2 = x.b.code;
ok("new code", x.s == 200, x);
sql(`update login_code set created_at=created_at-interval '6 minutes' where email='${em}'`);
x = await rq("POST", "/auth/code/login", { email: em, code: c2 });
ok("5 min expiry", x.s == 409, x);
for (let i = 3; i <= 6; i++) {
    newIp();
    sql(`update login_code set created_at=created_at-interval '20 seconds' where email='${em}'`);
    x = await rq("POST", "/auth/code", { email: em, captcha: await cap("code"), consent: await consent() });
    ok("code #" + i, i <= 5 ? x.s == 200 : x.s == 409, x);
    if (i == 5) c2 = x.b.code;
}
x = await rq("POST", "/auth/code/login", { email: em.toUpperCase(), code: c2 });
ok("login, any case", x.s == 200 && x.b.expiresIn == 3600 && keys(x.b, ["token", "expiresIn"]), x);
let T = x.b?.token;
x = await rq("POST", "/auth/code/login", { email: em, code: c2 });
ok("code works once", x.s == 409, x);
x = await rq("GET", "/auth/session", null, T);
x = await rq("GET", "/staff/tickets?from=2026-12-26&to=2026-12-26", null, T);
ok("client → staff 401", x.s == 401, x);
x = await rq("GET", "/tickets", null, T + "x");
ok("tampered 401", x.s == 401, x);
sec("бронь");
const D = (await deps(day(20))).filter((y) => y.freeSeats > 8),
    d = D[0].departure;
const free = async (i, dd = 20) => (await deps(day(dd))).find((y) => y.departure.id == i).freeSeats;
const f0 = await free(d.id);
newIp();
const k = id();
const many = await Promise.all([1, 2, 3].map(() => rq("POST", "/tickets", { departureId: d.id, passengers: 2 }, T, k)));
ok(
    "3 одинаковых запроса = 1 билет",
    many.every((y) => y.s == 201 && y.b.number == many[0].b.number),
    many,
);
const t = many[0].b;
ok(
    "ticket fields",
    keys(t, [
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
    ]),
    Object.keys(t),
);
ok(
    "ticket values",
    t.passengers == 2 &&
        t.seats.length == 2 &&
        t.status == "valid" &&
        t.source == "Сайт" &&
        t.issuer === null &&
        t.canCancel &&
        !t.canMarkAbsence &&
        t.email == "p***@example.test",
    t,
);
ok("free −2", (await free(d.id)) == f0 - 2);
for (const [b, s] of [
    [{ departureId: d.id, passengers: 0 }, 422],
    [{ departureId: d.id, passengers: 9 }, 409],
    [{ departureId: d.id, passengers: 101 }, 422],
    [{ passengers: 1 }, 422],
    [{ departureId: d.id }, 422],
    [{ departureId: 0, passengers: 1 }, 404],
    [{ departureId: 99999999, passengers: 1 }, 404],
    [{ departureId: 9999999999999, passengers: 1 }, "*"],
    [{ departureId: "abc", passengers: 1 }, 422],
    [{ departureId: d.id, passengers: 1.5 }, 422],
    [{ departureId: d.id, passengers: -1 }, 422],
]) {
    newIp();
    x = await rq("POST", "/tickets", b, T, id());
    ok("book " + JSON.stringify(b), s == "*" ? x.s < 500 : x.s == s, x);
}
newIp();
x = await rq("POST", "/tickets", { departureId: d.id, passengers: 1 }, T, "not-uuid");
ok("плохой ключ отклонён", x.s == 409 || x.s == 422, x);
x = await rq("POST", "/tickets", { departureId: d.id, passengers: 1, point: "Касса" }, T, id());
ok("point плаката", x.b.source == "Сайт · Касса", x.b?.source);
x = await rq("POST", "/tickets", { departureId: d.id, passengers: 1 }, T, id());
ok("третий билет на рейс", x.s == 409 && x.b.error == "Лимит билетов на этот рейс исчерпан", x);
x = await rq("POST", "/tickets", { departureId: D[1].departure.id, passengers: 1, point: "Взлом" }, T, id());
ok("unknown point", x.b.source == "Сайт", x.b?.source);
x = await rq("POST", "/tickets", { departureId: D[1].departure.id, passengers: 1 }, T, id());
ok("4-й билет", x.s == 201, x);
const last = x.b;
newIp();
for (const n of [3, 3, 4, 4]) {
    x = await rq("POST", "/tickets", { departureId: D[n].departure.id, passengers: 1 }, T, id());
    ok("билеты 5–8", x.s == 201, x);
}
x = await rq("POST", "/tickets", { departureId: D[5].departure.id, passengers: 1 }, T, id());
ok("9-й на день отказ", x.s == 409, x);
x = await rq("POST", "/tickets/" + last.number + "/move", { departureId: D[3].departure.id }, T, id());
ok("перенос третьим на рейс", x.s == 409 && x.b.error == "Лимит билетов на этот рейс исчерпан", x);
x = await rq("GET", "/tickets/" + last.number, null, T);
ok("после отказа билет действует", x.b.status == "valid", x.b);
x = await rq("POST", "/tickets/" + last.number + "/move", { departureId: D[2].departure.id }, T, id());
ok("перенос при полном лимите", x.s == 201, x);
const moved = x.b;
newIp();
const rl = [];
for (let i = 0; i < 12; i++)
    rl.push((await rq("POST", "/tickets", { departureId: d.id, passengers: 0 + 9 }, T, id())).s);
ok("10 броней/мин → 429", rl.slice(0, 10).every((s) => s == 409) && rl[10] == 429, rl);
sec("мои билеты");
newIp();
x = await rq("GET", "/tickets", null, T);
ok("list", x.s == 200 && x.b.length == 9, x.b.length);
x = await rq("GET", "/tickets/" + t.number, null, T);
ok("show", x.b?.token == t.token, x);
const T2 = await client(`q${process.pid}@example.test`);
x = await rq("GET", "/tickets/" + t.number, null, T2);
ok("чужой 404", x.s == 404, x);
for (const [m, p, b] of [
    ["DELETE", ""],
    ["POST", "/move", { departureId: D[1].departure.id }],
    ["POST", "/offer/accept"],
    ["DELETE", "/offer"],
    ["POST", "/resend", { token: "" }],
]) {
    x = await rq(m, "/tickets/" + t.number + p, b, T2, id());
}
x = await rq("POST", `/tickets/${t.number}/resend`, { token: t.token });
ok("гость с token resend 204", x.s == 204, x);
x = await rq("POST", `/tickets/${t.number}/resend`, { token: id() });
ok("гость с чужим token", x.s == 409, x);
x = await rq("POST", `/tickets/${t.number}/resend`, null, T);
ok("свой resend без тела 204", x.s == 204, x);
x = await rq("DELETE", "/tickets/" + t.number, null, T, id());
ok("отмена 204", x.s == 204, x);
x = await rq("DELETE", "/tickets/" + t.number, null, T, id());
ok("повтор отмены", x.s == 409, x);
x = await rq("POST", `/tickets/${t.number}/resend`, null, T);
ok("отменённый не шлём", x.s != 204, x);
sec("предел броней за сегодня");
{
    const T3 = await client(`h${process.pid}@example.test`);
    const targets = [];
    for (let n = 22; n < 34; n++) targets.push((await deps(day(n))).find((y) => y.freeSeats > 5).departure.id);
    // Different dates do not wait for each other, so the limit is checked under parallel requests.
    const all = await Promise.all(
        targets.map((departureId) => (newIp(), rq("POST", "/tickets", { departureId, passengers: 1 }, T3, id()))),
    );
    const done = all.filter((y) => y.s == 201);
    ok(
        "12 дат сразу: только 8 билетов",
        done.length == 8 && all.every((y) => y.s == 201 || /Сегодня вы забронировали/.test(y.b.error)),
        all.map((y) => [y.s, y.b.error]),
    );
    x = await rq("DELETE", "/tickets/" + done[0].b.number, null, T3, id());
    x = await rq("POST", "/tickets", { departureId: targets[11], passengers: 1 }, T3, id());
    ok("отменённая бронь тоже считается", x.s == 409 && /отменённые тоже/.test(x.b.error), x);
}
sec("закрытие рейса");
sql(`update departure set departs_at=(now() at time zone 'utc')+interval '14 minutes' where id=${D[2].departure.id}`);
x = (await deps(day(20))).find((y) => y.departure.id == D[2].departure.id);
ok("за 14 мин закрыт", x.bookingOpen === false && x.freeSeats === 0, x);
newIp();
x = await rq("POST", "/tickets", { departureId: D[2].departure.id, passengers: 1 }, T2, id());
ok("бронь закрыта", x.s == 409, x);
x = await rq("GET", "/tickets/" + moved.number, null, T);
ok("нет отмены", !x.b.canCancel && x.b.changeUntil === null, x.b);
x = await rq("DELETE", "/tickets/" + moved.number, null, T, id());
ok("отмена после закрытия 409", x.s == 409, x);
sec("последние места");
const E = (await deps(day(21)))[3].departure;
sql(`update departure set seat_limit=3 where id=${E.id}`);
const cl = [];
for (let i = 0; i < 4; i++) cl.push(await client(`r${i}x${process.pid}@example.test`));
newIp();
const race = await Promise.all(cl.map((c) => rq("POST", "/tickets", { departureId: E.id, passengers: 1 }, c, id())));
ok(
    "3 места, 4 покупателя",
    race.filter((y) => y.s == 201).length == 3 && race.filter((y) => y.s == 409).length == 1,
    race.map((y) => [y.s, y.b.error]),
);
ok("места разные", new Set(race.filter((y) => y.s == 201).flatMap((y) => y.b.seats)).size == 3);
ok("0 свободно", (await free(E.id, 21)) == 0);
sec("выход");
x = await rq("DELETE", "/auth/session", null, T);
ok("logout 204", x.s == 204, x);
x = await rq("GET", "/tickets", null, T);
ok("старый token 401", x.s == 401, x);
sql(`update client set blocked=true where email='q${process.pid}@example.test'`);
x = await rq("GET", "/tickets", null, T2);
ok("блокировка сразу", x.s == 401 || x.s == 403, x);
newIp();
x = await rq("POST", "/auth/code", { email: `q${process.pid}@example.test`, captcha: await cap("code") });
ok("блок: кода нет", x.s == 409, x);
end();
