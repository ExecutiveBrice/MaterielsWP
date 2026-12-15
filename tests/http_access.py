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


def check_page(session, allowed, can_manage_events=False):
    for view, page_id in fixtures["pages"].items():
        html, headers, _ = request(session, f"/?page_id={page_id}")
        assert "no-store" in headers.get("Cache-Control", "")
        if allowed:
            assert ('class="mwp-cards"' in html) == (view == "catalogue")
            assert ('class="mwp-calendar-days"' in html) == (view == "calendrier")
            assert ('name="materiels_wp_search"' in html) == (view == "catalogue")
            assert "workspace.css" in html and "workspace.js" in html
            if view == "catalogue":
                expected_times = [f"{hour:02d}:{minute:02d}" for hour in range(24) for minute in (0, 30)]
                for field in ("start_time", "end_time"):
                    options = re.search(rf'<select name="{field}"[^>]*>(.*?)</select>', html, re.DOTALL)
                    if can_manage_events:
                        assert options and re.findall(r'<option value="(\d{2}:\d{2})"', options[1]) == expected_times
                    else:
                        assert options is None
                filtered, _, _ = request(session, f"/?page_id={page_id}&materiels_wp_search=CORDE")
                assert 'class="mwp-card"' in filtered
                filtered, _, _ = request(session, f"/?page_id={page_id}&materiels_wp_search=introuvable")
                assert 'class="mwp-card"' not in filtered
        else:
            assert "Cet inventaire est réservé aux comptes autorisés." in html
            assert 'class="materiels-wp"' not in html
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
    check_page(session, allowed, name in ("logistics", "materials", "both", "wp-admin"))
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

wp_admin, wp_admin_headers = login("wp-admin")
html, _, _ = request(wp_admin, settings_page)
assert "<h1>Rôles Matériel</h1>" in html and "Administrateur Matériel (accès automatique)" in html
assert "<th scope=\"col\">Rôles WordPress</th>" in html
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

subscriber_role_cell = r"<small>\(mwp-subscriber\)</small></th>\s*<td>Subscriber</td>"
assert re.search(subscriber_role_cell, html)
html, _, _ = request(wp_admin, admin_post, form=form | {role_field: "materiels_wp_user"})
assert re.search(subscriber_role_cell, html)
check_page(subscriber, True)
html, _, _ = request(subscriber, admin_page)
assert "Ajouter une fiche" not in html
rest(subscriber, "membres-ca", 403, subscriber_headers)

html, _, _ = request(wp_admin, admin_post, form=form | {role_field: "materiels_wp_admin"})
assert re.search(subscriber_role_cell, html)
html, _, _ = request(subscriber, admin_page)
assert "Ajouter une fiche" in html
rest(subscriber, "membres-ca", 200, subscriber_headers)
request(subscriber, settings_page, 403)

html, _, _ = request(wp_admin, admin_post, form=form | {role_field: ""})
assert re.search(subscriber_role_cell, html)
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
    target_item = urllib.parse.parse_qs(urllib.parse.urlparse(path).query).get("materiels_wp_item", [None])[0]
    for markup in re.findall(r"<form\b.*?</form>", html, flags=re.DOTALL):
        fields = FormInputs(markup).inputs
        if kind == "loan" and target_item and fields.get("item_id") != target_item:
            continue
        if fields.get("operation") == kind:
            return {key: value for key, value in fields.items() if not key.startswith("wp-")}
    raise AssertionError((path, kind))


loans_resource = item_resource + "/emprunts"
hs_resource = item_resource + "/hors-service"
journal_resource = item_resource + "/journal"
rest(anonymous, "evenements", 401)
rest(subscriber, "evenements", 403, subscriber_headers)
assert rest(board, "evenements", 200, board_headers) == []
operation("evenements", {"name": "Sans dates"}, materials, materials_headers, 400)
operation("evenements", {"name": "Dates inversées", "start_at": "2099-12-06T18:00", "end_at": "2099-12-04T18:00"}, materials, materials_headers, 400)
operation("evenements", {"name": "Date invalide", "start_at": "2099-02-29T18:00", "end_at": "2099-03-01T18:00"}, materials, materials_headers, 400)
operation("evenements", {"name": "Heure inexistante", "start_at": "2027-03-28T02:30", "end_at": "2027-03-28T04:00"}, materials, materials_headers, 400)
for invalid_time in ("18:15", "18:45", "18:01"):
    operation("evenements", {"name": "Minutes invalides", "start_at": "2099-12-04T" + invalid_time, "end_at": "2099-12-06T18:00"}, materials, materials_headers, 400)
    operation("evenements", {"name": "Minutes invalides", "start_at": "2099-12-04T18:00", "end_at": "2099-12-06T" + invalid_time}, materials, materials_headers, 400)
operation("evenements", {"name": "Autrui", "borrower_id": members["Both"]}, board, board_headers, 403)
operation("evenements", {"name": "Sans accès", "borrower_id": fixtures["subscriber"]}, materials, materials_headers, 403)
operation(loans_resource, {"quantity": 1}, board, board_headers, 400)
operation(loans_resource, {"quantity": 1, "event_id": 999999}, board, board_headers, 404)

paris_now = datetime.now(ZoneInfo("Europe/Paris"))
paris_now = paris_now.replace(minute=(paris_now.minute // 30) * 30, second=0, microsecond=0)
local = lambda value: value.strftime("%Y-%m-%dT%H:%M")
now_start = local(paris_now)
now_end = local(paris_now + timedelta(days=1))
catalogue_page = f"/?page_id={fixtures['pages']['catalogue']}"
html, _, _ = request(board, catalogue_page)
assert "Créer un évènement" not in html and "Mes évènements à venir" not in html
operation("evenements", {"name": "Réunion", "start_at": now_start, "end_at": now_end}, board, board_headers, 403)
create = action_fields(materials, catalogue_page, "event_create")
meeting_form = create | {"name": "Réunion & mardi soir", "start_day": now_start[:10], "start_time": now_start[11:], "end_day": now_end[:10], "end_time": now_end[11:], "borrower_id": members["Board"]}
forbidden = submit(meeting_form, 403, session=board)
assert "La gestion des évènements est réservée" in forbidden
html = submit(meeting_form, session=materials)
assert "Réunion &amp; mardi soir" in html and "Aucun matériel associé" in html
meeting = rest(board, "evenements", 200, board_headers)[0]
assert meeting["borrower_id"] == members["Board"]
assert meeting["start_local"] == now_start and meeting["end_local"] == now_end
meeting_id = meeting["id"]
assert meeting["start_at"] == (paris_now).astimezone(ZoneInfo("UTC")).strftime("%Y-%m-%d %H:%M:00")


def event(name, start, end, borrower_id=members["Board"], session=materials, headers=materials_headers):
    return operation("evenements", {"name": name, "start_at": start, "end_at": end, "borrower_id": borrower_id}, session, headers)["event_id"]


def availability(event_id, item_id=item["id"]):
    rows = rest(board, f"evenements/{event_id}/materiels", 200, board_headers)
    return next(row["available_for_event"] for row in rows if row["id"] == item_id)


def assign(event_id, quantity, status=201, session=board, headers=board_headers, resource=loans_resource):
    return operation(resource, {"event_id": event_id, "quantity": quantity}, session, headers, status)


assert availability(meeting_id) == 8
assign(meeting_id, 9, 409)
operation(loans_resource, {"event_id": meeting_id, "quantity": "1.5"}, board, board_headers, 400)
# Actual HTML association form: dates and borrower come from the event.
borrow = action_fields(board, detail + f"&materiels_wp_event={meeting_id}", "loan")
assert "start_date" not in borrow and "due_date" not in borrow
submit(borrow | {"event_id": meeting_id, "quantity": 8}, session=board)
reservation = rest(board, journal_resource, 200, board_headers)[0]
assert reservation["kind"] == "reserve" and reservation["event_id"] == meeting_id
assert reservation["borrower_id"] == members["Board"]
assert availability(meeting_id) == 0
stock(8, 0, 0)
# Other borrowers cannot take over an event; administrators can manage it.
other_event = event("Autre emprunteur", now_start, now_end, members["Both"])
assign(other_event, 1, 403)
handover = f"{item_resource}/reservations/{reservation['id']}/remise"
loan_id = operation(handover, {"quantity": 1}, board, board_headers)["operation_id"]
stock(0, 8, 0)
returns_resource = f"{loans_resource}/{loan_id}/retours"
operation(returns_resource, {"quantity": 9}, board, board_headers, 409)
operation(returns_resource, {"quantity": 0}, board, board_headers, 400)
# A second physical handover is rejected.
operation(handover, {"quantity": 1}, board, board_headers, 409)
ret = action_fields(board, detail, "return")
submit(ret | {"quantity": 3}, session=board)
stock(3, 5, 0)
operation(returns_resource, {"quantity": 5}, materials, materials_headers)
stock(8, 0, 0)
operation(returns_resource, {"quantity": 1}, board, board_headers, 409)
assert availability(meeting_id) == 8
operation(hs_resource, {"quantity": 1, "reason": "Pied cassé"}, materials, materials_headers)
stock(7, 0, 1)

# Future commitments use the peak simultaneous quantity, not the sum over the period.
day = (paris_now + timedelta(days=60)).date().isoformat()
a = event("Matin", day + "T08:00", day + "T10:00")
b = event("Suite", day + "T10:00", day + "T12:00", members["Materials"])
span = event("NoëlFest & test", day + "T09:00", day + "T11:00")
ra = assign(a, 3)["operation_id"]
assign(b, 3, session=materials, headers=materials_headers)
assert availability(span) == 4
assert availability(a) == 4 and availability(b) == 4
rs = assign(span, 4)["operation_id"]
assert availability(span) == 0
assign(a, 1, 409)
operation(hs_resource, {"quantity": 2, "reason": "Réparation"}, materials, materials_headers, 409)
submit(edit_item | {"quantity": 7, "zone_id": reserve["id"]}, 409)
operation(f"{item_resource}/reservations/{ra}/remise", {"quantity": 1}, board, board_headers, 409)
# Cancellation releases only the relevant commitment.
operation(f"{item_resource}/reservations/{rs}/annulation", {"quantity": 1}, board, board_headers)
assert availability(span) == 4
operation(f"{item_resource}/reservations/{ra}/annulation", {"quantity": 1}, board, board_headers)
assert availability(a) == 7  # The following event starts exactly at this event's end.
assign(a, 7)
assert availability(b) == 4
# A distinct material can also be associated with the same event.
rope = next(row for row in rest(board, "materiels", 200, board_headers) if row["name"] == "Corde <test>")
assign(a, 2, resource=f"materiels/{rope['id']}/emprunts")
html, _, _ = request(board, catalogue_page + f"&materiels_wp_event={a}")
assert "Trépied modifié" in html and "Corde &lt;test&gt;" in html and "Matériel associé" in html
filtered, _, _ = request(board, catalogue_page + f"&materiels_wp_event={a}&materiels_wp_search=TREPIED")
assert 'class="mwp-card"' in filtered
assert f'name="materiels_wp_event" value="{a}"' in filtered

# The dedicated calendar shows all events with times directly in the monthly grid.
empty = event("Évènement sans matériel", day + "T18:00", day + "T20:00", fixtures["wp_admin"], wp_admin, wp_admin_headers)
calendar_page = f"/?page_id={fixtures['pages']['calendrier']}&materiels_wp_month={day[:7]}"
html, _, _ = request(board, calendar_page)
assert "Évènement sans matériel" in html and "NoëlFest &amp; test" in html
grid = re.search(r'<ol class="mwp-calendar-days".*?</ol>', html, re.DOTALL).group()
assert "Évènement sans matériel" in grid and "18:00 – 20:00" in grid
assert 'class="materiels-wp mwp-calendar-workspace alignfull"' in html
unfiltered, _, _ = request(
    board,
    calendar_page + f"&materiels_wp_event={a}&materiels_wp_search=introuvable&materiels_wp_filter_borrower=999999",
)
assert re.search(r'<ol class="mwp-calendar-days".*?</ol>', unfiltered, re.DOTALL).group() == grid
assert all(marker not in unfiltered for marker in ('class="mwp-fields"', 'class="mwp-agenda"', 'id="materiels-wp-event"'))
entries = rest(board, f"calendrier&start_date={day}&end_date={day}", 200, board_headers)
assert any(entry["event_id"] == a and entry["event_name"] == "Matin" for entry in entries)
assert not any(entry["id"] in (ra, rs) for entry in entries)
# End at midnight does not occupy the following day.
following = (date.fromisoformat(day) + timedelta(days=1)).isoformat()
midnight = event("Fin à minuit", day + "T22:00", following + "T00:00")
assign(midnight, 1)
entries = rest(board, f"calendrier&start_date={following}&end_date={following}", 200, board_headers)
assert not any(entry["event_id"] == midnight for entry in entries)
# Multi-day event, permissions, and source-of-truth protection.
festival_end = (date.fromisoformat(day) + timedelta(days=3)).isoformat()
festival = event("Festival", following + "T08:00", festival_end + "T23:00", members["Both"])
operation(loans_resource, {"event_id": festival, "quantity": 1, "borrower_id": members["Board"], "start_date": "2099-01-01"}, materials, materials_headers)
latest = rest(board, journal_resource, 200, board_headers)[0]
assert latest["borrower_id"] == members["Both"] and latest["start_date"] == following
festival_middle = (date.fromisoformat(following) + timedelta(days=1)).isoformat()
for festival_day, hours in ((following, "Début 08:00"), (festival_middle, ""), (festival_end, "Fin 23:00")):
    html, _, _ = request(board, f"/?page_id={fixtures['pages']['calendrier']}&materiels_wp_month={festival_day[:7]}")
    cell = re.search(rf'<time datetime="{festival_day}".*?</li>', html, re.DOTALL).group()
    event_card = re.search(r'<strong>Festival</strong>(.*?)</div>', cell, re.DOTALL).group(1).strip()
    assert event_card == (f"<span>{hours}</span>" if hours else "")
past = event("Terminé", local(paris_now - timedelta(days=2)), local(paris_now - timedelta(days=1)), members["Materials"])
assign(past, 1, 409, session=materials, headers=materials_headers)
ongoing = event("En cours", now_start, now_end, members["Materials"])

class EventEditors(HTMLParser):
    def __init__(self, html):
        super().__init__()
        self.events = {}
        self.feed(html)

    def handle_starttag(self, tag, attributes):
        data = dict(attributes).get("data-mwp-edit-event")
        if tag == "button" and data:
            row = json.loads(data)
            self.events[row["id"]] = row


html, _, _ = request(wp_admin, settings_page)
assert set(EventEditors(html).events) == {empty}
html, _, _ = request(materials, catalogue_page)
editors = EventEditors(html).events
assert set(editors) == {b}, (editors.keys(), past, ongoing, a, empty)
html_both, _, _ = request(both, catalogue_page)
assert set(EventEditors(html_both).events) == {festival}
assert "Modifier l’évènement" in html and "event-editor.js" in html
assert editors[b]["start_local"] == day + "T10:00"
event_form = {
    "action": "materiels_wp_save_event",
    "event_id": b,
    "_wpnonce": editors[b]["nonce"],
    "_wp_http_referer": catalogue_page,
    "borrower_id": members["Both"],
    "name": 'Suite & "reportée"',
    "start_day": day,
    "end_day": day,
    "start_time": "09:30",
    "end_time": "12:00",
}
request(board, admin_post, 403, form=event_form)
request(materials, admin_post, 403, form=event_form | {"event_id": a})
request(materials, admin_post, 400, form=event_form | {"start_day": (paris_now - timedelta(days=1)).date().isoformat()})
request(materials, admin_post, 409, form=event_form)
unchanged = next(row for row in rest(board, "evenements", 200, board_headers) if row["id"] == b)
assert unchanged["name"] == "Suite" and unchanged["start_local"] == day + "T10:00"
html, _, destination = request(
    materials, admin_post, form=event_form | {"start_day": following, "end_day": following}
)
assert "event_updated=1" in destination and "Évènement enregistré." in html
assert b not in EventEditors(html).events
html, _, _ = request(both, catalogue_page)
edited = EventEditors(html).events[b]
assert edited["name"] == event_form["name"] and edited["start_local"] == following + "T09:30"
request(materials, admin_post, 403, form=event_form)
reservation = next(row for row in rest(board, journal_resource, 200, board_headers) if row["event_id"] == b)
assert reservation["borrower_id"] == members["Both"] and reservation["start_date"] == following
print("Droits évènements · création par les administrateurs, édition des évènements à venir et rollback en cas de conflit")

# Existing reservations survive the migration and may still be handed over.
legacy = next(row for row in rest(board, f"materiels/{rope['id']}/journal", 200, board_headers)
              if row["kind"] == "reserve" and row["event_id"] is None)
legacy_loan = operation(f"materiels/{rope['id']}/reservations/{legacy['id']}/remise", {"quantity": 1}, both, both_headers)["operation_id"]
assert availability(a, rope["id"]) == 0  # Overdue physical loans block future events.
operation(f"materiels/{rope['id']}/emprunts/{legacy_loan}/retours", {"quantity": 12}, both, both_headers)
assert availability(a, rope["id"]) == 10
print("Évènements · formulaires, horaires de Paris, multi-jours, disponibilité, annulations, remises, retours et calendrier conformes")

# Concurrent future reservations must compete for the last unit.
race_item = next(row for row in rest(board, "materiels", 200, board_headers) if row["name"] == "Z Test dernière unité")
race_resource = f"materiels/{race_item['id']}"
race_events = [event("Concurrent 1", day + "T14:00", day + "T16:00"),
               event("Concurrent 2", day + "T14:00", day + "T16:00", members["Both"])]
barrier = threading.Barrier(2)


def race_borrow(session, headers, event_id):
    data = urllib.parse.urlencode({"quantity": 1, "event_id": event_id}).encode()
    req = urllib.request.Request(url + api + race_resource + "/emprunts", data=data, headers=headers)
    barrier.wait(timeout=10)
    try:
        with session.open(req, timeout=15) as result:
            return result.status
    except urllib.error.HTTPError as error:
        return error.code


with ThreadPoolExecutor(max_workers=2) as executor:
    first = executor.submit(race_borrow, board, board_headers, race_events[0])
    second = executor.submit(race_borrow, both, both_headers, race_events[1])
    assert sorted((first.result(), second.result())) == [201, 409]
race_journal = rest(board, race_resource + "/journal", 200, board_headers)
assert len(race_journal) == 1 and race_journal[0]["kind"] == "reserve"
assert availability(race_events[0], race_item["id"]) == 0
print("Concurrence · une seule réservation a obtenu la dernière unité")

# Keep a photo for the update and deactivation checks.
submit(edit_item | {"zone_id": reserve["id"], "photo_x": "100", "photo_zoom": "200"}, upload=image)
assert request(board, photo_path, headers=board_headers, binary=True)[0] == replacement
