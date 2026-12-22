# End-to-end tests

Disposable Nextcloud containers only (never a production server). The scripts drive `occ` through `docker exec` and use WebDAV, OCS and the app API over HTTP.

```bash
docker run -d --name nc-brain35 -p 8851:80 --tmpfs /tmp:size=400m \
  -e SQLITE_DATABASE=nc -e NEXTCLOUD_ADMIN_USER=admin -e NEXTCLOUD_ADMIN_PASSWORD=Adm1n-Brain-pw -e NEXTCLOUD_TRUSTED_DOMAINS=localhost \
  -v "$PWD":/src/companybrain:ro nextcloud:35
docker exec -u www-data nc-brain35 php occ app:install groupfolders     # for test_extras.py
docker exec -u www-data nc-brain35 php occ app:disable firstrunwizard   # for qa_playwright.py

python3 tests/e2e/test_authz.py     nc-brain35 8851    # shares, revocation, .nobrain, ACL-free cases, CSRF, deleted users, handover
python3 tests/e2e/storyline_demo.py nc-brain35 8851 && python3 tests/e2e/test_storyline.py nc-brain35 8851   # history of a topic, stale index
python3 tests/e2e/test_extras.py    nc-brain35 8851    # team folder ACL, external storage, trash, hostile files, rate limit
python3 tests/e2e/test_upgrade.py   nc-brain35 8851 old.tar.gz new.tar.gz
python3 tests/e2e/test_encryption.py nc-brain35 8851   # switches server-side encryption on: use a throw-away container
python3 tests/e2e/demo_data.py      nc-brain35 8851 && python3 tests/e2e/qa_playwright.py http://localhost:8851 out nc-brain35
```
The scripts copy the app from `/src/companybrain` into `custom_apps`, create users alice, bob, carol, dave, eve (and others) with test passwords, and are repeatable.
