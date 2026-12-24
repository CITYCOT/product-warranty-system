# HTTPS setup for local phone testing (Windows + XAMPP)

Phase 5D. This guide prepares HTTPS so a phone on the same Wi-Fi can open
Dammaanad and use its camera to scan warranty QR codes.

**Nothing in this guide was carried out during Phase 5D.** No certificate was
created or installed, Apache's configuration was not changed, no firewall port
was opened and nothing was exposed to the network. Each step below changes your
computer or phone, so do it yourself, deliberately, and keep the rollback steps
at hand.

## Why HTTPS is needed

Browsers allow the camera (`getUserMedia`) only on a *secure page*: an
`https://` address, or `http://localhost` / `http://127.0.0.1` on the same
computer. A phone that opens `http://192.168.1.50/lab3/web/` gets no camera.
Dammaanad then says so and suggests uploading a photo of the QR code, or
typing the code, instead. When `APP_PUBLIC_URL` is an `https://` address, the
page also offers a link to it. It never redirects by itself, so redirect loops
cannot happen.

Development on `http://localhost/lab3` keeps working unchanged. HTTPS is only
needed for other devices.

## What the application already does (implemented and tested in Phase 5D)

| Behaviour | Setting | Default |
|---|---|---|
| Links in QR codes and reset emails come from this address, never from the request's `Host` header | `APP_PUBLIC_URL` | `http://localhost/lab3` |
| Session cookie `Secure` flag | `SESSION_COOKIE_SECURE` | `auto`: Secure when the request is https, or always in production. `always`: Secure on every request |
| The cookie is always `HttpOnly` and `SameSite=Strict`; every change needs the `X-CSRF-Token` header | (fixed) | |
| `X-Forwarded-Proto` / `X-Forwarded-For` are believed only from these proxy addresses | `TRUSTED_PROXIES` | empty: nobody |
| HSTS header on the web pages (only when the request is https) | `HSTS_MAX_AGE` | `0` (off) |
| Production refuses to run (500 `CONFIGURATION_ERROR`, details in the PHP error log only) if `APP_PUBLIC_URL` is not `https://`, a CORS origin is not `https://`, or a setting is invalid | `APP_ENV=production` | |
| Security headers: `X-Content-Type-Options: nosniff`, `Referrer-Policy`, `X-Frame-Options`, and on web pages `Permissions-Policy: camera=(self)` | (fixed) | |

Check a configuration without starting anything:

```text
C:\xampp\php\php.exe cli\check_config.php            (add --db to test the database, --json for scripts)
```

It prints the settings it found (never passwords), then errors and warnings.
It exits with 0 when the configuration is ready and 1 when it is not.

All the assets are served from the same address as the page. Nothing loads
from another site, so no mixed-content warnings appear under HTTPS.

## Step 1: find the computer's LAN address

```text
ipconfig
```

Use the IPv4 address of the Wi-Fi adapter, for example `192.168.1.50`. A
router may hand out a different address another day. Reserve it in the
router (DHCP reservation), or use a host name that your network resolves. The
certificate must name exactly the address the phone types.

## Step 2: create a development certificate

Two options. Option A is simpler; option B needs nothing extra.

### Option A: mkcert (a separate tool; installing it is your decision)

[mkcert](https://github.com/FiloSottile/mkcert) creates a private certificate
authority (CA) and certificates signed by it. `mkcert -install` adds that CA to
the Windows trust store, which changes Windows' security settings. Only run it
if you accept that.

```text
mkcert -install
mkcert -cert-file C:\xampp\apache\conf\ssl.crt\dammaanad-lan.crt -key-file C:\xampp\apache\conf\ssl.key\dammaanad-lan.key 192.168.1.50 localhost 127.0.0.1
mkcert -CAROOT        (shows the folder that holds rootCA.pem, which the phone needs)
```

### Option B: XAMPP's own OpenSSL (OpenSSL 3.1.3 is bundled)

Work in a folder outside the project and the web root, readable only by you,
for example `C:\dammaanad-certs`. Replace `192.168.1.50` everywhere.

```text
cd /d C:\dammaanad-certs
set OPENSSL_CONF=C:\xampp\apache\conf\openssl.cnf
set OSSL=C:\xampp\apache\bin\openssl.exe

rem 1. A private development CA (keep dammaanad-dev-ca.key secret; never commit it)
%OSSL% req -x509 -new -newkey rsa:2048 -nodes -sha256 -days 825 ^
  -keyout dammaanad-dev-ca.key -out dammaanad-dev-ca.crt -subj "/CN=Dammaanad Development CA" ^
  -addext "basicConstraints=critical,CA:TRUE" -addext "keyUsage=critical,keyCertSign,cRLSign"

rem 2. The server certificate, valid 397 days (Apple devices refuse longer server certificates)
%OSSL% req -new -newkey rsa:2048 -nodes -keyout dammaanad-lan.key -out dammaanad-lan.csr -subj "/CN=192.168.1.50"
(echo basicConstraints=CA:FALSE
 echo keyUsage=critical,digitalSignature,keyEncipherment
 echo extendedKeyUsage=serverAuth
 echo subjectAltName=IP:192.168.1.50,DNS:localhost,IP:127.0.0.1) > lan.ext
%OSSL% x509 -req -in dammaanad-lan.csr -CA dammaanad-dev-ca.crt -CAkey dammaanad-dev-ca.key ^
  -CAcreateserial -out dammaanad-lan.crt -days 397 -sha256 -extfile lan.ext

rem 3. Check it: the output must list the IP under "Subject Alternative Name"
%OSSL% x509 -in dammaanad-lan.crt -noout -text | findstr /C:"IP Address" /C:"Not After"
```

Then copy `dammaanad-lan.crt` to `C:\xampp\apache\conf\ssl.crt\` and
`dammaanad-lan.key` to `C:\xampp\apache\conf\ssl.key\`. Copy only the
server's files. The CA key stays in `C:\dammaanad-certs`.

Certificate requirements that phones enforce:

- The address must appear in **subjectAltName**. Browsers ignore the common
  name.
- `extendedKeyUsage=serverAuth`.
- iPhone/iPad: a server certificate may be valid for at most 825 days; 397 days
  is the safe choice. SHA-256 and a key of at least 2048 bits are required.
- The phone trusts the certificate only after it trusts the **CA** that signed
  it (step 5). A certificate that signs itself, like XAMPP's bundled
  `server.crt`, is not enough for the camera on a phone.

The project's `.gitignore` excludes `*.crt`, `*.csr`, `*.key`, `*.pem`, `*.p12`,
`*.pfx`, `*.srl` and `deploy/certs/`, as a safety net. Still keep certificates
outside the project.

## Step 3: configure Apache

1. Back up `C:\xampp\apache\conf\extra\httpd-vhosts.conf` (for example, copy
   it to `httpd-vhosts.conf.before-https`).
2. Copy the `<VirtualHost *:443>` block from
   [deploy/apache/dammaanad-ssl.conf.example](../deploy/apache/dammaanad-ssl.conf.example)
   to the end of `httpd-vhosts.conf`. Set `ServerName`, the certificate paths
   and `APP_PUBLIC_URL` to your address.
   - XAMPP already loads `mod_ssl` and listens on 443
     (`conf\extra\httpd-ssl.conf`). `httpd-vhosts.conf` is included before
     `httpd-ssl.conf`, so this block becomes the default https site. That
     matters because phones send no server name when they connect to an IP
     address.
   - `SetEnv` values reach PHP through `getenv()` under XAMPP's mod_php.
3. Test the syntax: `C:\xampp\apache\bin\httpd.exe -t` must print
   `Syntax OK`.
4. Restart Apache from the XAMPP Control Panel.
5. On the computer, open `https://192.168.1.50/lab3/api/v1/health`. It should
   answer `{"data":{"api":"available",...}}`. A certificate warning here only
   means Windows does not trust the CA yet (only Option A installs it).

Do not enable the optional port-80 redirect until https works. The redirect is
done by Apache, never by the application.

## Step 4: let the phone reach the computer

The phone and the computer must be on the same Wi-Fi network, and Windows must
accept connections on port 443 on that network. Windows Defender Firewall
usually blocks incoming connections; allowing them changes a security setting
and needs an administrator. If you decide to do it, allow only the Private
network profile and only port 443, for example in an administrator prompt:

```text
netsh advfirewall firewall add rule name="Dammaanad HTTPS (LAN test)" dir=in action=allow protocol=TCP localport=443 profile=private
```

Rollback: `netsh advfirewall firewall delete rule name="Dammaanad HTTPS (LAN test)"`.
Never use the Public profile, never forward the port on your router, and remove
the rule when testing ends.

## Step 5: trust the development CA on the phone

Send the **CA certificate only** to the phone: `dammaanad-dev-ca.crt` (Option
B) or `rootCA.pem` from `mkcert -CAROOT` (Option A). Never send a `.key`
file. Remove the CA from the phone when testing is over: anyone holding the
CA key could create certificates that the phone trusts.

**Android** (menu names vary by manufacturer and version):

1. Copy the file to the phone, for example over USB.
2. Settings → Security (or "Security & privacy") → More security settings →
   Encryption & credentials → Install a certificate → **CA certificate** →
   confirm the warning → pick the file.
3. Chrome for Android trusts CA certificates added this way. Some other
   browsers use their own list. Firefox for Android, for example, needs its
   setting for third-party CA certificates turned on. Use Chrome for the test.
4. Remove later: Encryption & credentials → User credentials (or Trusted
   credentials → User) → select it → Remove.

**iPhone / iPad**:

1. AirDrop or email the `.crt`/`.pem` file to the device and open it. iOS
   says "Profile Downloaded".
2. Settings → General → VPN & Device Management → the downloaded profile →
   Install.
3. Settings → General → About → **Certificate Trust Settings** → turn on full
   trust for "Dammaanad Development CA". Without this step Safari still
   refuses the site.
4. Remove later: Settings → General → VPN & Device Management → the profile →
   Remove Profile.

## Step 6: test the camera on the phone

Open `https://192.168.1.50/lab3/web/?page=verify` and follow
[docs/QR_PHYSICAL_TESTING.md](QR_PHYSICAL_TESTING.md).

Camera permissions:

- The browser asks the first time **Start camera** is tapped. Dammaanad
  explains this beforehand: the picture is read on the device, and nothing is
  recorded or uploaded.
- **Refused by mistake.** Android Chrome: tap the icon left of the address →
  Permissions → Camera → Allow. iPhone Safari: tap "aA" in the address bar →
  Website Settings → Camera → Allow. Also check Settings → Safari → Camera.
- **Camera in use** by another app (video call, camera app): close it, then
  tap **Start camera** again. Dammaanad shows a "camera busy" message in this
  case.
- **Without a camera, or without https:** upload a photo of the QR code, or
  type the code under it. Both work on http as well.

## Test-only alternative without certificates

Chrome on Android and on desktop has an experimental flag that treats one
address as secure: open `chrome://flags/#unsafely-treat-insecure-origin-as-secure`,
enter `http://192.168.1.50`, enable it and relaunch. It still needs port 80
reachable (Step 4, with port 80 in place of 443). It weakens that browser's
protection for that address, so it suits a quick check only. Turn the flag off
afterwards. It proves nothing about a real HTTPS deployment.

## Rollback (undo everything)

1. Restore `httpd-vhosts.conf` from your backup (or delete the added block),
   run `httpd.exe -t`, and restart Apache. `http://localhost/lab3` works as
   before.
2. Delete the firewall rule (Step 4).
3. Remove the CA from every phone (Step 5).
4. Option A: `mkcert -uninstall` removes its CA from Windows. Option B:
   delete `C:\dammaanad-certs` and the two copied server files.
5. Unset any environment variables you added (`APP_PUBLIC_URL`,
   `SESSION_COOKIE_SECURE`, `HSTS_MAX_AGE`, `TRUSTED_PROXIES`).

## Production is different

A public deployment uses a certificate from a public certificate authority
(for example Let's Encrypt). Phones then need no CA installed. It also needs
`APP_ENV=production`, an `https://` `APP_PUBLIC_URL` and SMTP: see
[docs/DEPLOYMENT.md](DEPLOYMENT.md). Enable HSTS only once every page works
over https, starting with a short `HSTS_MAX_AGE` such as `300`.
