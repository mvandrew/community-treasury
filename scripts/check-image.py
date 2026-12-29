"""Check a local release image against an empty, disposable MariaDB instance."""

import http.client
import json
import os
import re
import secrets
import subprocess
import sys
import time
from html.parser import HTMLParser
from http.cookies import SimpleCookie
from urllib.parse import urlencode, unquote, urlsplit


def docker(*args, stdin=None):
    result = subprocess.run(
        ["docker", *args], input=stdin, text=True, capture_output=True, check=False
    )
    if result.returncode:
        # Never echo application output, request data or environment values.
        raise RuntimeError(f"docker {args[0]} failed")
    return result.stdout.strip()


def require(ok, message):
    if not ok:
        raise RuntimeError(message)


class Assets(HTMLParser):
    def __init__(self):
        super().__init__()
        self.urls = set()
        self.page = None
        self.reading_page = False

    def handle_starttag(self, tag, attrs):
        values = dict(attrs)
        if tag == "script" and "data-page" in values:
            self.reading_page = True
        if tag == "script" or (tag == "link" and values.get("rel") in ("stylesheet", "modulepreload", "preload")):
            url = values.get("src") or values.get("href")
            if url:
                self.urls.add(url)

    def handle_data(self, data):
        if self.reading_page:
            self.page = json.loads(data)
            self.reading_page = False


def check_http(port, password):
    cookies = {}

    def request(path, status, form=None):
        headers = {"Host": f"127.0.0.1:{port}", "Cookie": "; ".join(f"{k}={v}" for k, v in cookies.items())}
        body = None
        if form:
            headers["Content-Type"] = "application/x-www-form-urlencoded"
            headers["X-XSRF-TOKEN"] = unquote(cookies["XSRF-TOKEN"])
            body = urlencode(form)
        conn = http.client.HTTPConnection("127.0.0.1", port, timeout=15)
        try:
            conn.request("POST" if form else "GET", path, body, headers)
            response = conn.getresponse()
            data = response.read()
            require(response.status == status, f"{path}: HTTP {response.status}, expected {status}")
            for value in response.headers.get_all("Set-Cookie", []):
                cookies.update({k: v.value for k, v in SimpleCookie(value).items()})
            if status == 302:
                dest = urlsplit(response.getheader("Location", ""))
                require((dest.path or "/") == ("/" if form else "/login"), f"{path}: wrong redirect path")
                require(dest.netloc == headers["Host"], f"{path}: wrong redirect host")
            return data
        finally:
            conn.close()

    request("/", 302)
    request("/dashboard", 404)
    request("/login", 200)
    request("/login", 302, {"email": "check@example.test", "password": password})
    request("/dashboard", 404)
    manifest = json.loads(request("/build/manifest.json", 200))
    for theme in ("light", "dark"):
        cookies["appearance"] = theme
        html = request("/", 200).decode()
        require(f'data-appearance="{theme}"' in html and "@vite/client" not in html, "Wrong theme or dev server")
        assets = Assets()
        assets.feed(html)
        require(assets.page and assets.page["component"] == "dashboard", "Wrong home page")
        paths = {urlsplit(u).path for u in assets.urls}
        require(any(p.endswith(".js") for p in paths) and any(p.endswith(".css") for p in paths), "Missing JS/CSS")
        for entry in ("resources/css/app.css", "resources/js/app.tsx", "resources/js/pages/dashboard.tsx"):
            require("/build/" + manifest[entry]["file"] in paths, "Page does not use this build")
        for url in assets.urls:
            parsed = urlsplit(url)
            require(parsed.netloc in ("", f"127.0.0.1:{port}") and parsed.path.startswith("/build/"), "External asset")
            require(request(parsed.path, 200), "Empty asset")
        print(f"Dashboard {theme}: {len(paths)} assets OK")


def run_checks(ident, options, settings, key):
    for target, runner in (("test", "php"), ("stan", "env"), ("types", "env")):
        print(f"Running make {target}", flush=True)
        process = subprocess.Popen(
            ["docker", "run", "--rm", *options, *settings, "-e", "APP_ENV=testing",
             "-e", "APP_URL=http://localhost", ident, "sh", "-ec",
             key + f"; exec make SAIL={runner} {target}"],
            stdout=subprocess.PIPE, stderr=subprocess.STDOUT, text=True,
        )
        assert process.stdout is not None
        for line in process.stdout:
            summary = re.sub(r"\x1b\[[\d;]*m", "", line).strip()
            if summary.startswith(("Tests:", "Duration:", "[OK]")):
                print(summary, flush=True)
        require(process.wait() == 0, f"make {target} failed")


def verify(image, checks=False):
    ident = docker("image", "inspect", "--format", "{{.Id}}", image)
    require(docker("image", "inspect", "--format", "{{.Os}}/{{.Architecture}}", ident) == "linux/amd64", "Wrong platform")
    name = "treasury-" + secrets.token_hex(6)
    db = name + "-db"
    app = name + "-app"
    options = ["--network", name, "--platform", "linux/amd64", "--pull=never"]
    settings = ["-e", "APP_ENV=production", "-e", "APP_DEBUG=false", "-e", "DB_CONNECTION=mariadb",
                "-e", "DB_HOST=db", "-e", "DB_DATABASE=testing", "-e", "DB_USERNAME=root",
                "-e", "SESSION_DRIVER=database", "-e", "CACHE_STORE=array", "-e", "LOG_CHANNEL=stderr"]
    docker("network", "create", name)
    try:
        # MariaDB uses tmpfs and has no published port.
        docker("run", "-d", "--name", db, "--network", name, "--network-alias", "db",
               "--tmpfs", "/var/lib/mysql", "-e", "MARIADB_ALLOW_EMPTY_ROOT_PASSWORD=1",
               "-e", "MARIADB_DATABASE=testing", "mariadb:11")
        for _ in range(60):
            if subprocess.run(["docker", "exec", db, "healthcheck.sh", "--connect", "--innodb_initialized"],
                              capture_output=True).returncode == 0:
                break
            time.sleep(1)
        else:
            raise RuntimeError("MariaDB not ready")

        key = 'export APP_KEY="base64:$(php -r \'echo base64_encode(random_bytes(32));\')"'
        if checks:
            run_checks(ident, options, settings, key)
            return

        docker("run", "--rm", *options, ident, "sh", "-ec",
               'test -s public/build/manifest.json && test ! -e public/hot && test ! -e .env && test ! -d node_modules && test ! -d vendor/pestphp')
        # Use the same runtime for migration and login. Pass the test input only on stdin.
        password = secrets.token_urlsafe(32)
        initialize = r"""<?php
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (DB::connection()->getDatabaseName() !== 'testing' || config('database.connections.mariadb.host') !== 'db') exit(1);
if (Artisan::call('migrate', ['--force' => true]) !== 0) exit(2);
DB::table('users')->insert(['name' => 'Check', 'email' => 'check@example.test', 'email_verified_at' => now(),
    'password' => Hash::make('__VALUE__'), 'created_at' => now(), 'updated_at' => now()]);
"""
        docker("run", "--rm", "-i", *options, *settings, ident, "sh", "-ec",
               key + "; exec php", stdin=initialize.replace("__VALUE__", password))
        docker("run", "-d", "--name", app, *options, *settings, "-p", "127.0.0.1::8080", ident,
               "sh", "-ec", key + "; exec apache2-foreground")
        require(docker('inspect', '--format', '{{.State.Running}}', app) == 'true', 'HTTP container stopped')
        port = int(docker("port", app, "8080/tcp").rsplit(":", 1)[1])
        for _ in range(30):
            connection = http.client.HTTPConnection("127.0.0.1", port, timeout=2)
            try:
                connection.request("GET", "/robots.txt")
                if connection.getresponse().status == 200:
                    break
            except (ConnectionError, http.client.RemoteDisconnected, TimeoutError):
                pass
            finally:
                connection.close()
            time.sleep(1)
        else:
            raise RuntimeError("HTTP not ready")
        check_http(port, password)
        if os.getenv("GITHUB_OUTPUT"):
            # Pass the ID we actually ran, even if a local tag changes later.
            with open(os.environ["GITHUB_OUTPUT"], "a", encoding="utf-8") as output:
                print(f"image={ident}", file=output)
    finally:
        for resource in (app, db):
            subprocess.run(["docker", "rm", "-fv", resource], capture_output=True)
        docker("network", "rm", name)


if __name__ == "__main__":
    if len(sys.argv) not in (2, 3) or (len(sys.argv) == 3 and sys.argv[2] != "--checks"):
        sys.exit("Usage: check-image.py IMAGE [--checks]")
    try:
        verify(sys.argv[1], "--checks" in sys.argv)
    except RuntimeError as error:
        sys.exit(f"Image check failed: {error}")
    except (OSError, http.client.HTTPException, ValueError, KeyError) as error:
        sys.exit(f"Image check failed: {type(error).__name__}")
