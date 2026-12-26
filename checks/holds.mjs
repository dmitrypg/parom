import { id, sql, rq, cap, consent, client, staff, day, deps, sd, ok, sec, end, keys, newIp, PW } from "./lib.mjs";
let x;
const dd = day(19),
    dq = `from=${dd}&to=${dd}`;
sec("вход персонала");
newIp();
const lg = async (email, password) =>
    rq("POST", "/auth/password/login", { email, password, captcha: await cap("password") });
x = await lg("s5@example.test", PW);
ok("сотрудник 200", x.s == 200 && x.b.token, x);
for (let i = 1; i <= 5; i++) {
    x = await lg("s5@example.test", "wrong-password");
    ok("неверный " + i, x.s == 409 && x.b.error == "Неверная почта или пароль", x);
}
x = await lg("s5@example.test", PW);
ok("закрыт на 15 мин", x.s == 409 && /15 минут/.test(x.b.error), x);
sql(`update "user" set locked_until=now() at time zone 'utc' - interval '1 second' where email='s5@example.test'`);
x = await lg("s5@example.test", PW);
ok("открылся", x.s == 200, x);
newIp();
x = await lg("nobody@example.test", "wrong-password");
ok("нет такого: тот же текст", x.b.error == "Неверная почта или пароль", x);
x = await lg("ops@example.test", PW);
ok("админ 202", x.s == 202 && x.b.code, x);
let c = x.b.code;
x = await rq("POST", "/auth/code/login", { email: "ops@example.test", code: c });
ok("код админа не для клиента", x.s == 409, x);
x = await rq("POST", "/auth/code/login", { email: "ops@example.test", code: c, portal: "admin" });
ok("portal admin 422", x.s == 422, x);
x = await rq("POST", "/auth/code/login", { email: "ops@example.test", code: c, portal: "staff" });
ok("админ вошёл", x.s == 200, x);
const ad = x.b.token;
const s1 = await staff("s1@example.test"),
    s2 = await staff("s2@example.test"),
    s3 = await staff("s3@example.test"),
    ow = await staff("owner-holds@example.test");
for (const [n, t] of [
    ["s1", s1],
    ["s3", s3],
    ["ad", ad],
    ["ow", ow],
]) {
    x = await rq("GET", "/auth/session", null, t);
}
sec("отчёты");
newIp();
x = await rq("POST", "/staff/exports", { report: "bookings", format: "xlsx" }, s1);
ok("204", x.s == 204, x);
x = await rq("POST", "/staff/exports", { report: "bookings", format: "xlsx" }, s3);
ok("без права 403", x.s == 403, x);
x = await rq("POST", "/staff/exports", { report: "zz", format: "pdf" }, s1);
ok("422", x.s == 422 && x.b.violations.report && x.b.violations.format, x);
for (const r of ["boardings", "no_shows", "holds", "load", "staff_tickets"]) {
    x = await rq("POST", "/staff/exports", { report: r, format: "csv" }, s1);
    ok("export " + r, x.s == 204, x);
}
x = await rq("POST", "/staff/exports", { report: "load", format: "csv" }, ad);
ok("админ без права reports 403", x.s == 403, x);
x = await rq("POST", "/staff/exports", { report: "load", format: "csv" }, ow);
ok("владелец", x.s == 204, x);
sec("резервы");
newIp();
const R = await sd(s1, dd),
    F1 = R.find((y) => y.departure.direction.id == 1 && y.departure.transport.id == 1 && y.freeSeats > 20),
    A = F1.departure,
    O = R.find((y) => y.departure.direction.id == 2).departure;
const H = (b, t = s1, k = id()) =>
    rq(
        "POST",
        "/staff/holds",
        { departureId: A.id, seats: 3, until: new Date(Date.now() + 36e5).toISOString(), reason: "", ...b },
        t,
        k,
    );
const fr = async () => (await sd(s1, dd)).find((y) => y.departure.id == A.id);
let k = id();
x = await H({}, s1, k);
const h1 = x.b;
ok(
    "201 active",
    x.s == 201 &&
        h1.status == "active" &&
        keys(h1, [
            "id",
            "departure",
            "employee",
            "seats",
            "requested",
            "spent",
            "status",
            "expiresAt",
            "reason",
            "decidedBy",
        ]),
    x,
);
x = await H({}, s1, k);
ok("повтор 204", x.s == 204, x);
let f = await fr();
ok("места заняты", f.heldSeats == 3 && f.freeSeats == F1.freeSeats - 3, f);
x = (await deps(dd)).find((y) => y.departure.id == A.id);
ok("на сайте вычтены", x.freeSeats == f.freeSeats, x);
x = await H({ seats: 2 });
ok("сверх квоты без причины", x.s == 409 && x.b.error == "Укажите причину превышения квоты", x);
x = await H({ seats: 2, reason: "Группа" });
const h2 = x.b;
ok("pending", x.s == 201 && h2.status == "pending", x);
ok("ждущий не держит", (await fr()).heldSeats == 3);
x = await H({ seats: 1 });
ok("4-е место в квоте", x.b.status == "active", x);
for (let i = 0; i < 4; i++) x = await H({ seats: 5, reason: "r" });
ok("5 ждущих", x.s == 201, x);
x = await H({ seats: 5, reason: "r" });
ok("6-й 409", x.s == 409 && /Дождитесь/.test(x.b.error), x);
x = await H({ seats: 100000, reason: "много" }, s3);
ok("больше свободного нельзя", x.s == 409 && x.b.error == "Недостаточно мест", x);
x = await H({ seats: (await fr()).freeSeats + 1, reason: "много" }, s3);
ok("на одно больше свободного нельзя", x.s == 409 && x.b.error == "Недостаточно мест", x);
x = await H({ seats: 0 });
ok("0 → 422", x.s == 422, x);
x = await H({ until: "zz" });
ok("срок zz 422", x.s == 422, x);
x = await H({ until: new Date(Date.now() - 1e3).toISOString() }, s2);
ok("срок прошёл", x.s == 409 && x.b.error == "Срок резерва истёк", x);
x = await H({ reason: "x".repeat(501) });
ok("причина 501", x.s == 422, x);
x = await H({ departureId: O.id }, s2);
ok("чужой участок", x.s == 409 && x.b.error == "Резерв недоступен", x);
x = await H({ departureId: 0 });
ok("404", x.s == 404, x);
x = await H({ until: "2150-01-01T00:00:00Z" }, s2);
x = await H({ until: A.departsAt, seats: 1 }, s2);
ok("до снятия: −30 мин", x.s == 201 && new Date(x.b.expiresAt).getTime() == new Date(A.departsAt).getTime() - 18e5, x);
const h3 = x.b;
x = await rq("GET", "/staff/holds?" + dq, null, s2);
ok("только свои", x.b.length && x.b.every((y) => y.employee == "s2@example.test"), x.b);
newIp();
x = await rq("DELETE", "/staff/holds/" + h1.id, null, s2, id());
ok("чужой 403", x.s == 403, x);
x = await rq("DELETE", "/staff/holds/" + id(), null, s2, id());
ok("нет такого 409", x.s == 409 && x.b.error == "Резерв не найден", x);
x = await rq("DELETE", "/staff/holds/abc", null, s2, id());
sec("билет из резерва");
const is = (b, t = s1) =>
    rq("POST", "/staff/tickets", { departureId: A.id, passengers: 2, source: "Касса", ...b }, t, id());
const b4 = await fr();
x = await is({ holdId: h1.id });
ok("201", x.s == 201, x);
f = await fr();
ok(
    "свободные не изменились",
    f.freeSeats == b4.freeSeats && f.heldSeats == b4.heldSeats - 2 && f.soldSeats == b4.soldSeats + 2,
    [b4, f],
);
x = await is({ holdId: h1.id });
ok("мало мест в резерве", x.s == 409 && x.b.error == "Резерв недоступен", x);
x = await is({ holdId: h1.id, passengers: 1 }, s3);
ok("чужой резерв", x.s == 409, x);
x = await is({ holdId: h2.id });
ok("ждущий резерв", x.s == 409, x);
x = await is({ holdId: h1.id, passengers: 1 });
ok("остаток", x.s == 201, x);
x = (await rq("GET", "/staff/holds?" + dq, null, s1)).b.find((y) => y.id == h1.id);
ok("spent", x.status == "spent" && x.spent == 3 && x.seats == 0 && x.requested == 3, x);
x = await rq("DELETE", "/staff/holds/" + h1.id, null, s1, id());
ok("закрытый 409", x.s == 409 && x.b.error == "Резерв уже закрыт", x);
x = await H({ seats: 1 });
ok("квота помнит выданное", x.s == 409, x);
sec("отзыв, освобождение");
x = await rq("DELETE", "/staff/holds/" + h2.id, null, s1, id());
ok("отзыв 204", x.s == 204, x);
x = (await rq("GET", "/staff/holds?" + dq, null, s1)).b.find((y) => y.id == h2.id);
ok("cancelled", x.status == "cancelled", x);
x = await rq("DELETE", "/staff/holds/" + h3.id, null, s2, id());
ok("освобождён", x.s == 204, x);
x = (await rq("GET", "/staff/holds?" + dq, null, s2)).b.find((y) => y.id == h3.id);
ok("released", x.status == "released", x);
x = (await rq("GET", `/staff/overview?${dq}`, null, s1)).b;
ok("pendingHolds свои", x.pendingHolds == 4, x);
sec("истечение");
x = await H({ seats: 2 }, s2);
const h4 = x.b;
sql(`update seat_hold set expires_at=now() at time zone 'utc'-interval '1 second' where id='${h4.id}'`);
x = (await rq("GET", "/staff/holds?" + dq, null, s2)).b.find((y) => y.id == h4.id);
ok("expired сразу", x.status == "expired", x);
sec("письма админам");
sec("выход");
x = await rq("DELETE", "/auth/session", null, s3);
ok("204", x.s == 204, x);
x = await rq("GET", "/staff/holds?" + dq, null, s3);
ok("401", x.s == 401, x);
end();
