import { execFileSync } from "node:child_process";
import { existsSync, readFileSync } from "node:fs";
import { id, sql, rq, cap, consent, staff, day, deps, ok, sec, end, newIp, PW } from "./lib.mjs";
const box = process.env.CHECK_DIR + "/mail.jsonl";
const task = (t) =>
    execFileSync(process.env.CHECK_PHP, ["checks/maintenance.php", t], { env: JSON.parse(process.env.CHECK_MAIL_ENV) });
const wait = (ms) => new Promise((r) => setTimeout(r, ms));
const mails = (to) =>
    (existsSync(box) ? readFileSync(box, "utf8") : "")
        .split("\n")
        .filter((l) => l.includes(`"${to}"`))
        .map((l) => {
            const r = JSON.parse(l).raw;
            const subj = [...r.matchAll(/=\?utf-8\?Q\?(.*?)\?=/g)].map((m) => m[1]).join("");
            const dec = (s) =>
                Buffer.from(
                    s
                        .replace(/_/g, " ")
                        .replace(/=\r?\n/g, "")
                        .replace(/=([0-9A-F]{2})/g, (_, h) => String.fromCharCode(parseInt(h, 16))),
                    "latin1",
                ).toString();
            const m = r.match(/text\/plain[\s\S]*?\r\n\r\n([\s\S]*?)\r\n--/);
            return {
                subj: dec(subj) || r.match(/Subject: (.*)/)?.[1],
                text: m ? dec(m[1]) : "",
                png: /ticket\.png/.test(r),
                from: r.match(/From: (.*)/)?.[1],
            };
        });
const last = async (to, n) => {
    for (let i = 0; i < 20; i++) {
        const m = mails(to);
        if (m.length >= n) return m;
        await wait(700);
    }
    return mails(to);
};
let x;
const em = `mail${process.pid}@example.com`;
newIp();
sec("рабочий режим: код только в письме");
x = await rq("GET", "/site");
ok("demo=false, mail=true", x.b.demo === false && x.b.mailEnabled === true, [x.b.demo, x.b.mailEnabled]);
x = await rq("POST", "/auth/code", { email: em, captcha: await cap("code"), consent: await consent() });
ok("код не в ответе", x.s == 200 && !x.b.code, x);
let m = await last(em, 1);
ok("письмо с кодом", /\d{6}/.test(m[0]?.text), m);
const code = m[0].text.match(/\b\d{6}\b/)[0];
ok("код стёрт из базы", sql(`select info from notification where recipient='${em}'`) === "", 0);
x = await rq("POST", "/auth/code/login", { email: em, code });
ok("вход", x.s == 200, x);
const T = x.b.token;
x = await rq("POST", "/auth/password/login", {
    email: "admin@admin.ru",
    password: "x".repeat(12),
    captcha: await cap("password"),
});
ok("демо-вход закрыт", x.s == 409, x);
{
    const sk = "demo-staff-secret";
    x = await rq("POST", "/auth/password/login", {
        email: "admin@admin.ru",
        password: sk,
        captcha: await cap("password"),
    });
    ok("демо-пароль не действует при APP_DEMO=0", x.s == 409, x.s);
}
x = await rq("POST", "/auth/password/login", {
    email: "owner-mail@example.test",
    password: PW,
    captcha: await cap("password"),
});
ok("владелец 202 без кода", x.s == 202 && !x.b?.code, x);
m = await last("owner-mail@example.test", 1);
ok("код владельцу письмом", /\d{6}/.test(m.at(-1)?.text), m.length);
sec("письма по билету");
const d = (await deps(day(1))).filter((y) => y.freeSeats > 5 && y.bookingOpen).map((y) => y.departure);
x = await rq("POST", "/tickets", { departureId: d[0].id, passengers: 2 }, T, id());
const t = x.b;
ok("бронь", x.s == 201, x);
m = await last(em, 2);
ok("билет с QR", m[1]?.png && m[1].text.includes(t.number) && m[1].text.includes("Посадка:"), m[1]);
x = await rq("POST", `/tickets/${t.number}/resend`, {}, T);
ok("копия", x.s == 204);
m = await last(em, 3);
ok("копия с QR", m[2]?.png, m[2]?.subj);
task("remind");
m = await last(em, 4);
ok("напоминание с QR", m[3]?.png, m[3]);
task("remind");
await wait(1500);
ok("второй запуск без дублей", mails(em).length == 4, mails(em).length);
x = await rq("POST", `/tickets/${t.number}/move`, { departureId: d[1].id }, T, id());
const t2 = x.b;
ok("перенос", x.s == 201, x);
m = await last(em, 5);
ok("письмо Перенос, новый билет", m[4]?.png && m[4].text.includes(t2.number), m[4]);
x = await rq("DELETE", "/tickets/" + t2.number, null, T, id());
m = await last(em, 6);
ok("отмена без QR", m[5] && !m[5].png && m[5].text.includes("отменён"), m[5]);
sec("срок резерва и письмо");
newIp();
const s1 = (
    await rq("POST", "/auth/password/login", { email: "s5@example.test", password: PW, captcha: await cap("password") })
).b.token;
x = await rq("POST", "/staff/holds", { departureId: d[2].id, seats: 1, until: d[2].departsAt, reason: "" }, s1, id());
if (x.s == 201 && x.b.status == "active") {
    sql(`update seat_hold set expires_at=now() at time zone 'utc'-interval '1 minute' where id='${x.b.id}'`);
    const n = mails("s5@example.test").length;
    task("expireHolds");
    m = await last("s5@example.test", n + 1);
    ok("письмо «Истечение»", m.length == n + 1, m.length);
    ok("статус в базе", sql(`select status from seat_hold where id='${x.b.id}'`) == "expired");
}
sec("удаление почты через год");
sql(`update departure set service_date=current_date-366 where id=${d[1].id}`);
task("forgetPassengers");
ok(
    "почта удалена из билета и письма",
    sql(`select coalesce(email,'-') from ticket where number='${t2.number}'`) == "-" &&
        sql(
            `select count(*) from notification n join ticket t on t.id=n.ticket_id where t.number='${t2.number}' and recipient<>''`,
        ) == "0",
);
end();
