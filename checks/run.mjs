// Checks the project against the contracts in docs/. See checks/README.md.
import { execFileSync, spawn } from "node:child_process";
import { existsSync, mkdirSync, readFileSync, rmSync, writeFileSync, openSync, appendFileSync } from "node:fs";
import { gunzipSync } from "node:zlib";
import net from "node:net";
import path from "node:path";

const root = path.resolve(import.meta.dirname, ".."),
    dir = path.join(root, "var/checks"),
    PG = 55433,
    WEB = 8795,
    MAIL_WEB = 8796,
    SMTP = 8797,
    password = "check-password-1";
// Groups of one phase run in parallel. The second phase changes departure times directly in the database,
// and the third one changes the texts, documents and ticket settings that other groups read.
const phases = [
    ["admin", "holds", "mail", "site.browser", "staff.browser", "admin.browser"],
    ["guest", "staff"],
    ["content.browser"],
];

const only = process.argv.slice(2),
    known = phases.flat();
if (only.some((x) => !known.includes(x))) {
    console.error("Есть группы: " + known.join(", "));
    process.exit(2);
}

const sh = (file, args, options = {}) =>
    execFileSync(file, args, { cwd: root, encoding: "utf8", maxBuffer: 1e8, ...options })?.trim();
const first = (list) => list.find((x) => x && existsSync(path.join(x, "initdb")));
const pgBin = first([
    process.env.PG_BIN,
    ...[18, 17, 16].flatMap((v) => [
        `/opt/homebrew/opt/postgresql@${v}/bin`,
        `/usr/local/opt/postgresql@${v}/bin`,
        `/usr/lib/postgresql/${v}/bin`,
    ]),
]);
if (!pgBin) {
    console.error("Нужен PostgreSQL 16 или новее. Папку с initdb можно указать в PG_BIN.");
    process.exit(2);
}
const php = process.env.PHP_BIN || sh("symfony", ["php", "-r", "echo PHP_BINARY;"]);

const busy = (port) =>
    new Promise((done) => {
        const socket = net.connect(port, "127.0.0.1", () => (socket.destroy(), done(true)));
        socket.on("error", () => done(false));
    });
for (const port of [PG, WEB, MAIL_WEB, SMTP])
    if (await busy(port)) {
        console.error(`Порт ${port} занят. Возможно, проверка уже идёт.`);
        process.exit(2);
    }

rmSync(dir, { recursive: true, force: true });
mkdirSync(path.join(dir, "shots"), { recursive: true });

const env = {
    ...process.env,
    LC_ALL: "en_US.UTF-8",
    APP_ENV: "prod",
    APP_DEBUG: "0",
    APP_DEMO: "1",
    APP_SECRET: "check",
    APP_CACHE_DIR: path.join(dir, "cache"),
    APP_LOG_DIR: path.join(dir, "log"),
    APP_SHARE_DIR: path.join(dir, "share"),
    DEFAULT_URI: "http://127.0.0.1:" + WEB,
    DATABASE_URL: `postgresql://check:check@127.0.0.1:${PG}/check?serverVersion=16&charset=utf8`,
    MAILER_DSN: "null://null",
    MESSENGER_TRANSPORT_DSN: "doctrine://default?auto_setup=0",
    LOCK_DSN: "flock",
    SMARTCAPTCHA_CLIENT_KEY: "",
    SMARTCAPTCHA_SERVER_KEY: "",
    STAFF_SECRET: "demo-staff-secret",
    ADMIN_SECRET: "demo-admin-secret",
    NO_SHOW_MINUTES: "120",
    TICKET_RETENTION_DAYS: "365",
    TRUSTED_PROXIES: "127.0.0.1",
    JWT_SECRET_KEY: path.join(dir, "private.pem"),
    JWT_PUBLIC_KEY: path.join(dir, "public.pem"),
    JWT_PASSPHRASE: "",
    PHP_CLI_SERVER_WORKERS: "4",
};
const mailEnv = {
    ...env,
    APP_DEMO: "0",
    MAILER_DSN: "smtp://127.0.0.1:" + SMTP,
    DEFAULT_URI: "http://127.0.0.1:" + MAIL_WEB,
};
const console_ = (...args) => sh(php, ["bin/console", ...args, "--no-interaction"], { env });
const sql = (input) =>
    sh(
        path.join(pgBin, "psql"),
        ["-h", "127.0.0.1", "-p", PG, "-U", "check", "-d", "check", "-qAt", "-v", "ON_ERROR_STOP=1"],
        { input },
    );

const children = [];
let pgStarted = false;
const start = (file, args, extra, log) => {
    const out = openSync(path.join(dir, log), "a");
    children.push(spawn(file, args, { cwd: root, env: extra, stdio: ["ignore", out, out], detached: true }));
};
const stop = () => {
    // The PHP server starts workers of its own, so the whole process group is stopped.
    for (const child of children.splice(0))
        try {
            process.kill(child.spawnargs.includes("-S") || child.spawnargs.includes("async") ? -child.pid : child.pid);
        } catch {}
    smtp?.close();
    if (pgStarted) {
        pgStarted = false;
        try {
            sh(path.join(pgBin, "pg_ctl"), ["-D", path.join(dir, "pg"), "-m", "immediate", "stop"]);
        } catch {}
    }
    for (const x of ["pg", "cache", "share"]) rmSync(path.join(dir, x), { recursive: true, force: true });
};
process.on("SIGINT", () => (stop(), process.exit(130)));

// Letters stay in var/checks/mail.jsonl and never leave the computer.
const smtp = net.createServer((socket) => {
    let buffer = "",
        data = false,
        to = [];
    const say = (x) => socket.write(x + "\r\n");
    socket.on("error", () => {});
    socket.setEncoding("latin1");
    say("220 check");
    socket.on("data", (chunk) => {
        buffer += chunk;
        for (;;) {
            const end = buffer.indexOf(data ? "\r\n.\r\n" : "\r\n");
            if (end < 0) return;
            const line = buffer.slice(0, end);
            buffer = buffer.slice(end + (data ? 5 : 2));
            if (data) {
                appendFileSync(path.join(dir, "mail.jsonl"), JSON.stringify({ to, raw: line }) + "\n");
                data = false;
                to = [];
                say("250 ok");
            } else if (/^DATA/i.test(line)) ((data = true), say("354 go"));
            else if (/^RCPT TO:/i.test(line)) (to.push(line.slice(8).replace(/[<>\s]/g, "")), say("250 ok"));
            else if (/^QUIT/i.test(line)) (say("221 bye"), socket.end());
            else say("250 ok");
        }
    });
});

async function prepare() {
    sh(path.join(pgBin, "initdb"), ["-D", path.join(dir, "pg"), "-U", "check", "--auth=trust", "-E", "UTF8"], { env });
    sh(
        path.join(pgBin, "pg_ctl"),
        [
            "-D",
            path.join(dir, "pg"),
            "-l",
            path.join(dir, "pg.log"),
            "-w",
            "-o",
            `-p ${PG} -c listen_addresses=127.0.0.1 -c unix_socket_directories='' -c fsync=off`,
            "start",
        ],
        { env, stdio: "ignore" },
    );
    pgStarted = true;
    sh(path.join(pgBin, "createdb"), ["-h", "127.0.0.1", "-p", PG, "-U", "check", "check"]);
    sql(gunzipSync(readFileSync(path.join(root, "database/parom.sql.gz"))).toString());
    console_("cache:clear", "--quiet");
    console_("doctrine:migrations:migrate", "--allow-no-migration", "--quiet");
    console_("lexik:jwt:generate-keypair", "--quiet");
    const hash = sh(php, ["-r", `echo password_hash('${password}', PASSWORD_BCRYPT, ['cost' => 4]);`]);
    const user = (email, role, rights, r = "null", v = "null", point = "null") =>
        `('${email}@example.test','${role}',false,'${hash}',0,1,'${JSON.stringify(rights)}',now(),${r},${v},${point},false)`;
    const all = ["reports", "ops", "config", "people"];
    sql(`
    SET search_path TO public;
    DELETE FROM limit_rule;
    UPDATE departure SET status = 'published', seat_limit = v.capacity, close_minutes = NULL FROM vehicle v WHERE v.id = vehicle_id AND status = 'cancelled';
    INSERT INTO "user"(email, role, blocked, password_hash, failed_logins, token_version, rights, created_at, direction_id, transport_id, point_id, deleted) VALUES
    ${[
        user("s1", "staff", ["reports"]),
        user("s2", "staff", ["reports"], 1, 1),
        user("s3", "staff", []),
        user(
            "s4",
            "staff",
            [],
            "null",
            "null",
            "(SELECT id FROM boarding_point WHERE direction_id = 2 AND transport_id = 2)",
        ),
        user("s5", "staff", []),
        user("ops", "admin", ["ops"]),
        user("norights", "admin", []),
        // Each group has its own owner: one address gets only 5 login codes per hour.
        ...["admin", "holds", "mail", "site", "panel", "easy", "content"].map((x) => user("owner-" + x, "owner", all)),
    ].join(",\n")};`);
    // The dump gets older, so the timetable is continued from today.
    sh(php, ["checks/maintenance.php", "fillSchedule"], { env });
    smtp.listen(SMTP, "127.0.0.1");
    const serve = (port) => ["-d", "variables_order=EGPCS", "-S", "127.0.0.1:" + port, "-t", "public"];
    start(php, serve(WEB), env, "web.log");
    start(php, serve(MAIL_WEB), mailEnv, "mail-web.log");
    start(php, ["bin/console", "messenger:consume", "async", "--sleep=0.2"], mailEnv, "worker.log");
    for (const port of [WEB, MAIL_WEB]) {
        for (let i = 0; i < 50 && !(await busy(port)); i++) await new Promise((r) => setTimeout(r, 100));
        // The site must use the temporary database, not the one from .env.local.
        const answer = await fetch(`http://127.0.0.1:${port}/api/v1/captcha`, {
            method: "POST",
            headers: { "Content-Type": "application/json" },
            body: '{"purpose":"code"}',
        });
        const { id } = await answer.json();
        if (!/^[0-9a-f-]{36}$/.test(id) || sql(`SELECT count(*) FROM captcha_challenge WHERE id = '${id}'`) !== "1")
            throw Error("Сайт подключился не к временной базе. Проверка остановлена.");
    }
}

const runGroup = (name) =>
    new Promise((done) => {
        const since = Date.now(),
            child = spawn(process.execPath, [path.join(import.meta.dirname, name + ".mjs")], {
                cwd: root,
                env: {
                    ...process.env,
                    CHECK_URL: "http://127.0.0.1:" + (name === "mail" ? MAIL_WEB : WEB),
                    CHECK_PSQL: path.join(pgBin, "psql"),
                    CHECK_PG: PG,
                    CHECK_PASSWORD: password,
                    CHECK_GROUP: known.indexOf(name) + 1,
                    CHECK_DIR: dir,
                    CHECK_PHP: php,
                    CHECK_MAIL_ENV: JSON.stringify(mailEnv),
                },
            });
        children.push(child);
        let out = "";
        child.stdout.on("data", (x) => (out += x));
        child.stderr.on("data", (x) => (out += x));
        child.on("close", (code) => {
            const total = out.match(/^ИТОГ (\d+) из (\d+)$/m),
                ok = code === 0 && total && total[1] === total[2];
            console.log(
                `${ok ? "✓" : "✗"} ${name.padEnd(14)} ${total ? `${total[1]} из ${total[2]}` : "прервана"}, ${Math.round((Date.now() - since) / 1000)} с`,
            );
            writeFileSync(path.join(dir, name + ".log"), out);
            if (!ok || process.env.VERBOSE)
                console.log(
                    out
                        .replace(/^ИТОГ.*\n/m, "")
                        .trimEnd()
                        .replace(/^/gm, "    "),
                );
            done(ok);
        });
    });

let ok = true;
try {
    await prepare();
    for (const phase of phases)
        ok =
            (await Promise.all(phase.filter((x) => !only.length || only.includes(x)).map(runGroup))).every(Boolean) &&
            ok;
    const errors = ["web.log", "mail-web.log", "worker.log"]
        .flatMap((x) => readFileSync(path.join(dir, x), "utf8").split("\n"))
        .filter((x) => /\[critical\]|\.CRITICAL|PHP (Fatal|Warning|Parse)/.test(x));
    if (errors.length)
        ((ok = false),
            console.log(
                "✗ ошибки сервера:\n    " + [...new Set(errors.map((x) => x.slice(0, 300)))].slice(0, 5).join("\n    "),
            ));
} catch (e) {
    ok = false;
    console.error(String(e.stderr || e.message).trim());
} finally {
    stop();
}
console.log(ok ? "Всё в порядке" : "Есть ошибки. Подробности и снимки экранов: var/checks");
process.exit(ok ? 0 : 1);
