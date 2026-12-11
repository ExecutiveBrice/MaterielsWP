import http.cookiejar
import json
import re
import struct
import sys
import threading
import urllib.error
import urllib.parse
import urllib.request
import zlib
from html.parser import HTMLParser
from concurrent.futures import ThreadPoolExecutor
from datetime import datetime, date, timedelta
from zoneinfo import ZoneInfo


class FormInputs(HTMLParser):
    def __init__(self, html):
        super().__init__()
        self.inputs = {}
        self.images = []
        self.feed(html)

    def handle_starttag(self, tag, attributes):
        attributes = dict(attributes)
        if tag == "input" and "name" in attributes:
            self.inputs[attributes["name"]] = attributes.get("value", "")
        if tag == "img" and "src" in attributes:
            self.images.append(attributes["src"])


def new_session():
    return urllib.request.build_opener(
        urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar())
    )


def request(session, path, status=200, *, form=None, headers=None, upload=None, binary=False):
    data = urllib.parse.urlencode(form, doseq=True).encode() if form else None
    headers = dict(headers or {})
    if upload is not None:
        boundary = b"materiels-wp-http-test"
        parts = [
            f'Content-Disposition: form-data; name="{name}"\r\n\r\n{value}'.encode()
            for name, value in form.items()
        ]
        parts.append(b'Content-Disposition: form-data; name="photo"; filename="photo.png"\r\n'
                     b'Content-Type: image/png\r\n\r\n' + upload)
        data = b"".join(b"--" + boundary + b"\r\n" + part + b"\r\n" for part in parts)
        data += b"--" + boundary + b"--\r\n"
        headers["Content-Type"] = "multipart/form-data; boundary=" + boundary.decode()
    req = urllib.request.Request(url + path, data=data, headers=headers or {})
    try:
        response = session.open(req, timeout=15)
    except urllib.error.HTTPError as error:
        response = error
    with response:
        assert response.status == status, (path, response.status, status)
        body = response.read()
        return body if binary else body.decode(), response.headers, response.url


def login(name):
    session = new_session()
    request(session, "/wp-login.php")
    _, _, destination = request(
        session,
        "/wp-login.php",
        form={"log": "mwp-" + name, "pwd": password, "testcookie": 1, "redirect_to": url + page},
    )
    assert "wp-login.php" not in destination, name
    nonce, _, _ = request(session, "/wp-admin/admin-ajax.php?action=rest-nonce")
    assert len(nonce) == 10, name
    return session, {"X-WP-Nonce": nonce}


def check_page(session, allowed):
    html, headers, _ = request(session, page)
    assert "no-store" in headers.get("Cache-Control", "")
    if allowed:
        assert 'class="materiels-wp"' in html
        assert 'class="mwp-card"' in html and 'class="mwp-month"' in html
        assert all(f'name="materiels_wp_filter_{key}"' in html for key in ("item", "zone", "status", "borrower"))
        assert "Corde &lt;test&gt;" in html and "Réserve" in html
        assert "Corde <test>" not in html
    else:
        assert "Cet inventaire est réservé aux comptes autorisés." in html
        assert "Corde" not in html and 'class="materiels-wp"' not in html


def rest(session, resource, status, headers=None):
    body, response_headers, _ = request(session, api + resource, status, headers=headers)
    assert "no-store" in response_headers.get("Cache-Control", ""), resource
    return json.loads(body)


url, password, fixtures = sys.argv[1:]
fixtures = json.loads(fixtures)
page = f"/?page_id={fixtures['page']}"
admin_page = "/wp-admin/admin.php?page=materiels-wp"
settings_page = admin_page + "-settings"
admin_post = "/wp-admin/admin-post.php"
api = "/?rest_route=/materiels-wp/v1/"
routes = ("materiels", "zonages", "membres-ca")
anonymous = new_session()
check_page(anonymous, False)
_, _, login_url = request(anonymous, admin_page)
assert "wp-login.php" in login_url
for route in routes:
    rest(anonymous, route, 401)
print("Visiteur anonyme · shortcode protégé, redirection et API 401")

for name in ("board", "logistics", "materials", "both", "subscriber", "wp-admin"):
    session, headers = login(name)
    allowed = name != "subscriber"
    check_page(session, allowed)
    html, _, _ = request(session, admin_page, 200 if allowed else 403)
    assert ("<code>[materiels_wp]</code>" in html) == (name == "wp-admin"), name
    assert ('/wp-admin/post-new.php?post_type=page">Créer une page</a>' in html) == (name == "wp-admin"), name
    if allowed:
        assert 'id="toplevel_page_materiels-wp"' in html
        assert "Corde &lt;test&gt;" in html
        assert rest(session, "materiels", 200, headers)[0]["quantity"] == 12
        assert rest(session, "zonages", 200, headers)[0]["name"] == "Réserve"
    else:
        assert "Corde" not in html
        rest(session, "materiels", 403, headers)
        rest(session, "zonages", 403, headers)
    if name in ("logistics", "materials", "both", "wp-admin"):
        members = rest(session, "membres-ca", 200, headers)
        assert {member["name"] for member in members} >= {"Board", "Both", "Logistics", "Materials"}
        assert fixtures["wp_admin"] in {member["id"] for member in members}
        assert fixtures["subscriber"] not in {member["id"] for member in members}
    else:
        rest(session, "membres-ca", 403, headers)
    if allowed:
        rest(session, "materiels", 401)
    print(f"{name} · shortcode, menu et routes REST conformes")

wp_admin, _ = login("wp-admin")
html, _, _ = request(wp_admin, settings_page)
assert "Réglages Matériel" in html and "Administrateur Matériel (accès automatique)" in html
fields = FormInputs(html).inputs
subscriber, subscriber_headers = login("subscriber")
materials, materials_headers = login("materials")
request(materials, settings_page, 403)

target = fixtures["subscriber"]
nonce = f"_mwp_role_nonce_{target}"
role_field = f"roles[{target}]"
form = {"action": "materiels_wp_save_role", "user_id": target, nonce: fields[nonce]}
request(materials, admin_post, 403, form=form | {role_field: "materiels_wp_admin"})
request(wp_admin, admin_post, 403, form=form | {nonce: "invalide", role_field: "materiels_wp_admin"})
request(wp_admin, admin_post, 400, form=form | {role_field: "manage_options"})
request(wp_admin, admin_post, 403, form=form | {"user_id": fixtures["wp_admin"], role_field: ""})

request(wp_admin, admin_post, form=form | {role_field: "materiels_wp_user"})
check_page(subscriber, True)
html, _, _ = request(subscriber, admin_page)
assert "Ajouter une fiche" not in html
rest(subscriber, "membres-ca", 403, subscriber_headers)

request(wp_admin, admin_post, form=form | {role_field: "materiels_wp_admin"})
html, _, _ = request(subscriber, admin_page)
assert "Ajouter une fiche" in html
rest(subscriber, "membres-ca", 200, subscriber_headers)
request(subscriber, settings_page, 403)

request(wp_admin, admin_post, form=form | {role_field: ""})
check_page(subscriber, False)
rest(subscriber, "materiels", 403, subscriber_headers)
legacy_id = fixtures["both"]
legacy_nonce = f"_mwp_role_nonce_{legacy_id}"
legacy_role = f"roles[{legacy_id}]"
legacy_form = {"action": "materiels_wp_save_role", "user_id": legacy_id, legacy_nonce: fields[legacy_nonce]}
legacy, legacy_headers = login("both")
request(wp_admin, admin_post, form=legacy_form | {legacy_role: ""})
rest(legacy, "materiels", 403, legacy_headers)
request(wp_admin, admin_post, form=legacy_form | {legacy_role: "materiels_wp_admin"})
rest(legacy, "membres-ca", 200, legacy_headers)
print("Réglages Matériel · attribution, changement et révocation, accès et nonce vérifiés")


def catalog_form(path, operation):
    html, _, _ = request(logistics, path)
    for markup in re.findall(r"<form\b.*?</form>", html, flags=re.DOTALL):
        fields = FormInputs(markup).inputs
        if fields.get("operation") == operation:
            return {key: fields[key] for key in ("action", "operation", "id", "_wpnonce")}
    raise AssertionError((path, operation))


def submit(form, status=200, *, upload=None, session=None):
    return request(session or logistics, "/wp-admin/admin-post.php", status, form=form, upload=upload)[0]


def striped_png():
    def chunk(kind, data):
        return struct.pack(">I", len(data)) + kind + data + struct.pack(">I", zlib.crc32(kind + data))

    row = b"\0" + b"\xff\0\0" * 60 + b"\0\0\xff" * 60
    return (b"\x89PNG\r\n\x1a\n" + chunk(b"IHDR", struct.pack(">IIBBBBB", 120, 60, 8, 2, 0, 0, 0))
            + chunk(b"IDAT", zlib.compress(row * 60)) + chunk(b"IEND", b""))


def jpeg_dimensions(jpeg):
    assert jpeg.startswith(b"\xff\xd8"), jpeg[:20]
    position = 2
    while jpeg[position] == 255:
        marker = jpeg[position + 1]
        if marker in (0xC0, 0xC1, 0xC2):
            height, width = struct.unpack_from(">HH", jpeg, position + 5)
            return width, height
        position += 2 + struct.unpack_from(">H", jpeg, position + 2)[0]
    raise AssertionError("Dimensions JPEG introuvables")


logistics, logistics_headers = login("logistics")
board, board_headers = login("board")
zones_page = admin_page + "&view=zones"
new_zone = catalog_form(zones_page, "save_zone") | {"name": "Atelier test", "color": "#a01948"}
submit(new_zone, 403, session=board)
submit(new_zone | {"_wpnonce": "invalide"}, 403)
submit(new_zone | {"color": "a01948"}, 400)
assert "Atelier test" in submit(new_zone)
zone = next(zone for zone in rest(board, "zonages", 200, board_headers) if zone["name"] == "Atelier test")
zone_path = zones_page + f"&edit_zone={zone['id']}"
edit_zone = catalog_form(zone_path, "save_zone")
submit(edit_zone | {"name": "Atelier nord", "color": "#26805e"})
zone = next(entry for entry in rest(board, "zonages", 200, board_headers) if entry["id"] == zone["id"])
assert zone["name"] == "Atelier nord" and zone["color"] == "#26805e"

new_item = catalog_form(admin_page + "&edit_item=0", "save_item")
new_item |= {"name": "Trépied test", "quantity": "9", "zone_id": zone["id"], "photo_x": "0", "photo_zoom": "200"}
submit(new_item | {"quantity": "0"}, 400)
submit(new_item | {"quantity": "2.5"}, 400)
submit(new_item | {"zone_id": "999999"}, 400)
submit(new_item, 400, upload=b"fichier invalide")
image = striped_png()
assert "Trépied test" in submit(new_item, upload=image)

catalog = rest(board, "materiels", 200, board_headers)
item = next(entry for entry in catalog if entry["name"] == "Trépied test")
assert item["quantity"] == 9 and item["zone"] == zone
assert next(entry for entry in catalog if entry["name"] == "Corde <test>")["photo_url"] is None
photo_path = item["photo_url"].removeprefix(url)
photo, headers, _ = request(board, photo_path, headers=board_headers, binary=True)
assert headers.get_content_type() == "image/jpeg" and "no-store" in headers["Cache-Control"]
assert jpeg_dimensions(photo) == (40, 30)
request(anonymous, photo_path, 401)
request(board, photo_path, 401)
request(subscriber, photo_path, 403, headers=subscriber_headers)

for path in (page, admin_page):
    html, _, _ = request(board, path)
    assert all(value in html for value in ("Trépied test", "Atelier nord", "#26805e"))
    image_path = next(
        src.removeprefix(url) for src in FormInputs(html).images
        if "_wpnonce=" in src and f"/materiels/{item['id']}/photo" in urllib.parse.unquote(src)
    )
    assert request(board, image_path, binary=True)[0] == photo
    assert "Ajouter une fiche" not in html

delete_zone = catalog_form(zone_path, "delete_zone")
assert "encore utilisé" in submit(delete_zone, 409)
item_path = admin_page + f"&edit_item={item['id']}"
edit_item = catalog_form(item_path, "save_item") | {"name": "Trépied modifié", "quantity": "8", "zone_id": zone["id"]}
submit(edit_item)
assert request(board, photo_path, headers=board_headers, binary=True)[0] == photo
submit(edit_item | {"photo_x": "100", "photo_zoom": "200"}, upload=image)
replacement = request(board, photo_path, headers=board_headers, binary=True)[0]
assert jpeg_dimensions(replacement) == (40, 30) and replacement != photo

reserve = next(zone for zone in rest(board, "zonages", 200, board_headers) if zone["name"] == "Réserve")
submit(edit_item | {"remove_photo": "1", "zone_id": reserve["id"]})
request(board, photo_path, 404, headers=board_headers)
submit(delete_zone)
assert all(entry["id"] != zone["id"] for entry in rest(board, "zonages", 200, board_headers))
updated = next(entry for entry in rest(board, "materiels", 200, board_headers) if entry["id"] == item["id"])
assert updated["name"] == "Trépied modifié" and updated["quantity"] == 8
assert updated["zone"] == reserve and updated["photo_url"] is None
print("Catalogue · création et modification, photo privée recadrée puis remplacée et retirée, suppression du zonage après réaffectation")

materials, materials_headers = login("materials")
both, both_headers = login("both")
members = {entry["name"]: entry["id"] for entry in rest(materials, "membres-ca", 200, materials_headers)}
item_resource = f"materiels/{item['id']}"
detail = page + f"&materiels_wp_item={item['id']}"


def operation(resource, form, session, headers, status=201):
    body, result_headers, _ = request(session, api + resource, status, form=form, headers=headers)
    assert "no-store" in result_headers["Cache-Control"]
    return json.loads(body)


def stock(available, borrowed, hs):
    entries = rest(board, "materiels", 200, board_headers)
    entry = next(entry for entry in entries if entry["id"] == item["id"])
    assert (entry["available"], entry["borrowed"], entry["out_of_service"]) == (available, borrowed, hs), entry


def action_fields(session, path, kind):
    html, _, _ = request(session, path)
    for markup in re.findall(r"<form\b.*?</form>", html, flags=re.DOTALL):
        fields = FormInputs(markup).inputs
        if fields.get("operation") == kind:
            return {key: value for key, value in fields.items() if not key.startswith("wp-")}
    raise AssertionError((path, kind))


loans_resource = item_resource + "/emprunts"
hs_resource = item_resource + "/hors-service"
journal_resource = item_resource + "/journal"
assert rest(board, journal_resource, 200, board_headers) == []
rest(anonymous, journal_resource, 401)
rest(subscriber, journal_resource, 403, subscriber_headers)
operation(loans_resource, {"quantity": 1}, board, {}, 401)
operation(loans_resource, {"quantity": 1, "borrower_id": members["Both"]}, board, board_headers, 403)
operation(loans_resource, {"quantity": 1, "borrower_id": fixtures["subscriber"]}, materials, materials_headers, 403)
operation(loans_resource, {"quantity": 1, "start_date": "2099-01-02", "due_date": "2099-01-01"}, board, board_headers, 400)
operation(loans_resource, {"quantity": 1, "start_date": "2025-02-29"}, board, board_headers, 400)
operation(loans_resource, {"quantity": "1.5"}, board, board_headers, 400)
operation(loans_resource, {"quantity": 9}, board, board_headers, 409)

# Submit the shortcode borrow form and return form through their actual entry point.
borrow = action_fields(board, detail, "loan") | {"quantity": 8}
assert "Opération enregistrée." in submit(borrow, session=board)
journal = rest(logistics, journal_resource, 200, logistics_headers)
assert len(journal) == 1
original = journal[0]
today_paris = datetime.now(ZoneInfo("Europe/Paris")).date().isoformat()
assert original["kind"] == "loan" and original["quantity"] == 8
assert original["actor_id"] == original["borrower_id"] == members["Board"]
assert original["actor_name"] == original["borrower_name"] == "Board"
assert original["start_date"] == today_paris and original["due_date"] > today_paris
stock(0, 8, 0)
loan_id = original["id"]
returns_resource = f"{loans_resource}/{loan_id}/retours"
operation(returns_resource, {"quantity": 9}, board, board_headers, 409)
assert "8 à rendre" in request(board, detail)[0]
partial = action_fields(board, detail, "return") | {"quantity": 3}
assert "5 à rendre" in submit(partial, session=board)
stock(3, 5, 0)

operation(hs_resource, {"quantity": 1, "reason": "À réparer"}, board, board_headers, 403)
operation(hs_resource, {"quantity": 1, "reason": "  "}, materials, materials_headers, 400)
operation(hs_resource, {"quantity": 4, "reason": "À réparer"}, materials, materials_headers, 409)
assert operation(hs_resource, {"quantity": 0}, materials, materials_headers, 200)["operation_id"] is None
operation(hs_resource, {"quantity": 1, "reason": "Pied cassé"}, materials, materials_headers)
stock(2, 5, 1)
submit(edit_item | {"quantity": "5", "zone_id": reserve["id"]}, 409)

# The delegated loan reuses units just released by the partial return.
delegated_id = operation(loans_resource, {"quantity": 2, "borrower_id": members["Both"]}, materials, materials_headers)["operation_id"]
stock(0, 7, 1)
delegated_returns = f"{loans_resource}/{delegated_id}/retours"
operation(delegated_returns, {"quantity": 1}, board, board_headers, 403)
operation(returns_resource, {"quantity": 5}, materials, materials_headers)
stock(5, 2, 1)
operation(returns_resource, {"quantity": 1}, board, board_headers, 409)
operation(delegated_returns, {"quantity": 2}, both, both_headers)
stock(7, 0, 1)
operation(hs_resource, {"quantity": 0, "reason": "Pied remplacé"}, materials, materials_headers)
stock(8, 0, 0)

journal = rest(logistics, journal_resource, 200, logistics_headers)
assert len(journal) == 7
assert [(entry["quantity"], entry["actor_name"], entry["borrower_name"]) for entry in reversed(journal)
        if entry["loan_id"] == loan_id] == [(3, "Board", "Board"), (5, "Materials", "Board")]
assert [(entry["quantity"], entry["previous_quantity"], entry["reason"]) for entry in reversed(journal)
        if entry["kind"] == "hs"] == [(1, 0, "Pied cassé"), (-1, 1, "Pied remplacé")]
delegated = next(entry for entry in journal if entry["id"] == delegated_id)
assert delegated["actor_name"] == "Materials" and delegated["borrower_id"] == members["Both"]
for entry in journal:
    assert entry["actor_id"] > 0 and entry["actor_name"]
    datetime.strptime(entry["recorded_at"], "%Y-%m-%d %H:%M:%S")
admin_detail = admin_page + f"&materiels_wp_item={item['id']}"
html, _, _ = request(materials, admin_detail)
assert all(value in html for value in ("Rapporté", "Pied remplacé", 'name="borrower_id"'))
assert 'value="return"' not in html
html, _, _ = request(board, admin_detail)
assert "Pied cassé" in html and 'value="loan"' in html and 'value="hs"' not in html
print("Prêts et retours · droits, libération immédiate du stock, hors service et journal vérifiés")

yesterday = (date.fromisoformat(today_paris) - timedelta(days=1)).isoformat()
future = (date.fromisoformat(today_paris) + timedelta(days=2)).isoformat()


def calendar(start, end, session=logistics, headers=logistics_headers, status=200):
    return rest(session, f"calendrier&start_date={start}&end_date={end}", status, headers)


def item_calendar(start, end, item_id):
    return {entry["id"]: entry for entry in calendar(start, end) if entry["item_id"] == item_id}


calendar(future, today_paris, status=400)
calendar("2025-02-29", today_paris, status=400)
calendar(future, future, anonymous, {}, 401)
calendar(future, future, subscriber, subscriber_headers, 403)

# Open reservations can overlap even when all units are currently on loan.
busy_id = operation(loans_resource, {"quantity": 7}, board, board_headers)["operation_id"]
operation(hs_resource, {"quantity": 1, "reason": "À réparer"}, materials, materials_headers)
form = {"quantity": 7, "start_date": future, "due_date": future}
operation(loans_resource, form | {"quantity": 8}, board, board_headers, 409)
previous_ids = {entry["id"] for entry in rest(board, journal_resource, 200, board_headers)}
borrow = action_fields(board, detail, "loan") | form
assert "Opération enregistrée." in submit(borrow, session=board)
reservation = next(entry for entry in rest(board, journal_resource, 200, board_headers)
                   if entry["id"] not in previous_ids)
first = reservation["id"]
assert reservation["kind"] == "reserve" and reservation["status"] == "scheduled"
second = operation(loans_resource, form | {"borrower_id": members["Both"]}, materials, materials_headers)["operation_id"]
stock(0, 7, 1)
assert next(entry for entry in rest(board, "materiels", 200, board_headers) if entry["id"] == item["id"])["reserved"] == 14
future_entries = item_calendar(future, future, item["id"])
assert set(future_entries) == {first, second}, future_entries
assert all(entry["status"] == "scheduled" for entry in future_entries.values())
assert item_calendar(today_paris, today_paris, item["id"])[busy_id]["status"] == "in_progress"

filtered_page = page + "&" + urllib.parse.urlencode({
    "materiels_wp_month": future[:7],
    "materiels_wp_filter_item": item["id"],
    "materiels_wp_filter_zone": updated["zone"]["id"],
    "materiels_wp_filter_status": "reserved",
    "materiels_wp_filter_borrower": members["Both"],
})
html, _, _ = request(logistics, filtered_page)
assert html.count('class="mwp-card"') == 1
agenda = html.split('<ul class="mwp-agenda">', 1)[1].split("</ul>", 1)[0]
assert "Both" in agenda and "Board" not in agenda and "Programmé" in agenda
unmatched_page = filtered_page.replace("filter_status=reserved", "filter_status=borrowed")
html, _, _ = request(logistics, unmatched_page)
assert 'class="mwp-card"' not in html and "Aucun matériel ne correspond aux filtres." in html
detail_html, _, _ = request(board, filtered_page + f"&materiels_wp_item={item['id']}")
assert re.search(r'data-mwp-route="[^"]+/emprunts"', detail_html)
assert re.search(r'data-mwp-route="[^"]+/retours"', detail_html)
assert re.search(r'data-mwp-route="[^"]+/annulation"', detail_html)

reservations_resource = item_resource + "/reservations"
operation(f"{reservations_resource}/{first}/remise", {"submit": 1}, board, board_headers, 409)
operation(f"{reservations_resource}/{second}/annulation", {"submit": 1}, board, board_headers, 403)
calendar_page = detail + f"&materiels_wp_calendar_start={future}&materiels_wp_calendar_end={future}"
html = request(board, calendar_page)[0]
assert 'id="materiels-wp-calendar" open' in html and "Programmé" in html
assert 'value="handover"' not in html
assert "Opération enregistrée." in submit(action_fields(board, calendar_page, "cancel"), session=board)
assert set(item_calendar(future, future, item["id"])) == {second}
operation(f"{reservations_resource}/{first}/annulation", {"submit": 1}, board, board_headers, 409)
operation(f"{reservations_resource}/{second}/annulation", {"submit": 1}, materials, materials_headers)
assert not item_calendar(future, future, item["id"])
html = request(board, calendar_page)[0]
assert "Aucune opération sur cette période." in html and "Programmé" not in html
assert "Annulation de la réservation" in html and 'value="cancel"' not in html
journal = rest(logistics, journal_resource, 200, logistics_headers)
assert {entry["id"] for entry in journal if entry.get("status") == "cancelled"} == {first, second}
assert {(entry["reservation_id"], entry["actor_name"]) for entry in journal if entry["kind"] == "cancel"} == {
    (first, "Board"), (second, "Materials")
}
assert next(entry for entry in rest(board, "materiels", 200, board_headers) if entry["id"] == item["id"])["reserved"] == 0
print("Réservations · chevauchement accepté, droits vérifiés et annulations conservées au journal seulement")

pickup_item = next(entry for entry in rest(board, "materiels", 200, board_headers) if entry["name"] == "Corde <test>")
pickup_item_resource = f"materiels/{pickup_item['id']}"
pickup_journal = pickup_item_resource + "/journal"
pickup_detail = page + f"&materiels_wp_item={pickup_item['id']}"
eligible = rest(both, pickup_journal, 200, both_headers)[0]["id"]
handover = f"{pickup_item_resource}/reservations/{eligible}/remise"
overdue = operation(pickup_item_resource + "/emprunts",
                    {"quantity": 1, "start_date": yesterday, "due_date": yesterday}, both, both_headers)["operation_id"]
assert item_calendar(yesterday, yesterday, pickup_item["id"])[eligible]["status"] == "scheduled"
today_entries = item_calendar(today_paris, today_paris, pickup_item["id"])
assert eligible not in today_entries and today_entries[overdue]["status"] == "overdue"
operation(handover, {"submit": 1}, board, board_headers, 403)
operation(handover, {"submit": 1}, materials, materials_headers, 409)
operation(f"{pickup_item_resource}/emprunts/{overdue}/retours", {"quantity": 1}, both, both_headers)
assert "Opération enregistrée." in submit(action_fields(both, pickup_detail, "handover"), session=both)
operation(handover, {"submit": 1}, materials, materials_headers, 409)
journal = rest(both, pickup_journal, 200, both_headers)
pickup_loan = next(entry for entry in journal if entry["reservation_id"] == eligible and entry["kind"] == "loan")
assert any(entry["id"] == eligible and entry["status"] == "handed_over" for entry in journal)
assert pickup_loan["quantity"] == 12 and pickup_loan["start_date"] == yesterday
assert next(entry for entry in rest(board, "materiels", 200, board_headers) if entry["id"] == pickup_item["id"])["available"] == 0
pickup_returns = f"{pickup_item_resource}/emprunts/{pickup_loan['id']}/retours"
partial_id = operation(pickup_returns, {"quantity": 5}, both, both_headers)["operation_id"]
today_entries = item_calendar(today_paris, today_paris, pickup_item["id"])
assert today_entries[pickup_loan["id"]]["remaining"] == 7
assert today_entries[partial_id]["status"] == "returned"
last_return = operation(pickup_returns, {"quantity": 7}, materials, materials_headers)["operation_id"]
today_entries = item_calendar(today_paris, today_paris, pickup_item["id"])
assert today_entries[pickup_loan["id"]]["status"] == "completed"
assert today_entries[last_return]["start_date"] == today_entries[last_return]["end_date"] == today_paris
assert last_return not in item_calendar(yesterday, yesterday, pickup_item["id"])
print("Remise et calendrier · stock réel, réservation échue, dépassement et retours partiels vérifiés")

race_item = next(entry for entry in rest(board, "materiels", 200, board_headers)
                 if entry["name"] == "Z Test dernière unité")
race_resource = f"materiels/{race_item['id']}"
race_url = url + api + race_resource + "/emprunts"
barrier = threading.Barrier(2)


def race_borrow(session, headers):
    req = urllib.request.Request(race_url, data=b"quantity=1", headers=headers)
    barrier.wait(timeout=10)
    try:
        with session.open(req, timeout=15) as result:
            return result.status
    except urllib.error.HTTPError as error:
        return error.code


with ThreadPoolExecutor(max_workers=2) as executor:
    first = executor.submit(race_borrow, board, board_headers)
    second = executor.submit(race_borrow, both, both_headers)
    assert sorted((first.result(), second.result())) == [201, 409]
race_journal = rest(board, race_resource + "/journal", 200, board_headers)
assert len(race_journal) == 1 and race_journal[0]["quantity"] == 1
entry = next(entry for entry in rest(board, "materiels", 200, board_headers) if entry["id"] == race_item["id"])
assert entry["available"] == 0 and entry["borrowed"] == 1
print("Concurrence · une seule des deux demandes a obtenu la dernière unité")

# Keep a photo for the update and deactivation checks.
submit(edit_item | {"zone_id": reserve["id"], "photo_x": "100", "photo_zoom": "200"}, upload=image)
assert request(board, photo_path, headers=board_headers, binary=True)[0] == replacement
