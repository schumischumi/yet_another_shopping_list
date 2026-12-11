#!/usr/bin/env python3
"""HTTP-level E2E for the Yet Another Shopping List API.

Runs against a live Nextcloud dev container (default http://localhost:8080,
admin/admin). Unit tests only cover the service layer — this script exercises
the actual HTTP wiring, catching the bug class where a request-body key does
not match a controller parameter name (Nextcloud binds parameters by name;
a mismatch yields a bare 400 from the dispatcher).

Every call uses the exact payload shape src/api.js sends.

Usage:
    python3 tools/httpe2e.py [base-url]
"""
import http.cookiejar
import json
import re
import sys
import urllib.error
import urllib.parse
import urllib.request

BASE = (sys.argv[1] if len(sys.argv) > 1 else 'http://localhost:8080').rstrip('/')
USER, PASSWORD = 'admin', 'admin'
API = BASE + '/apps/yet_another_shopping_list/api'

jar = http.cookiejar.CookieJar()
opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar))

failures = []


def check(name, cond, detail=''):
    print(('PASS ' if cond else 'FAIL ') + name + ('' if cond else '  -> ' + str(detail)))
    if not cond:
        failures.append(name)


def request(method, path, data=None, headers=None, form=None):
    url = path if path.startswith('http') else BASE + path
    body, hdrs = None, dict(headers or {})
    if isinstance(data, bytes):
        body = data
    elif data is not None:
        body = json.dumps(data).encode()
        hdrs['Content-Type'] = 'application/json'
    if form is not None:
        body = urllib.parse.urlencode(form).encode()
        hdrs['Content-Type'] = 'application/x-www-form-urlencoded'
    req = urllib.request.Request(url, data=body, method=method, headers=hdrs)
    try:
        resp = opener.open(req)
        return resp.status, resp.read()
    except urllib.error.HTTPError as e:
        return e.code, e.read()


def api(method, path, data=None):
    status, payload = request(method, path, data=data, headers={'requesttoken': TOKEN})
    try:
        return status, json.loads(payload)
    except Exception:
        return status, payload


# --- login -----------------------------------------------------------------
status, page = request('GET', '/login')
check('login page reachable', status == 200, status)
m = re.search(rb'data-requesttoken="([^"]+)"', page)
check('requesttoken found on login page', m is not None)
if not m:
    sys.exit(1)
login_token = m.group(1).decode()

status, _ = request('POST', '/login', form={
    'user': USER, 'password': PASSWORD,
    'requesttoken': login_token, 'rememberme': '1',
}, headers={'Origin': BASE})
check('login succeeds', status == 200, status)

status, page = request('GET', '/apps/dashboard/')
m = re.search(rb'data-requesttoken="([^"]+)"', page)
check('authenticated session (dashboard)', status == 200 and m is not None, status)
if not m:
    sys.exit(1)
TOKEN = m.group(1).decode()

# --- groups ----------------------------------------------------------------
status, body = api('GET', API + '/groups')
check('GET /groups', status == 200 and isinstance(body, dict), (status, body))

status, body = api('POST', API + '/groups', {
    'name': 'E2E Gruppe',
    'items': [{'name': 'Mehl', 'qty': '200 g'}, {'name': 'Äpfel', 'qty': '4'}],
})
check('POST /groups (create)', status == 200 and body.get('id'), (status, body))
group_id = body.get('id', '')

status, body = api('PUT', f'{API}/groups/{group_id}', {
    'name': 'E2E Gruppe bearbeitet',
    'items': [{'name': 'Mehl', 'qty': '250 g'}],
})
check('PUT /groups/{id} (update)', status == 200 and body.get('name') == 'E2E Gruppe bearbeitet', (status, body))

status, body = api('POST', API + '/groups/reorder', {'ids': [group_id]})
check('POST /groups/reorder', status == 200, (status, body))

# --- lists -----------------------------------------------------------------
status, body = api('POST', API + '/lists', {'name': 'E2E Liste'})
check('POST /lists (create)', status == 200 and body.get('id'), (status, body))
list_id = body.get('id', '')

status, body = api('POST', f'{API}/lists/{list_id}/items', {'name': 'Seife', 'qty': '3'})
check('POST /lists/{id}/items (add item — wiring)', status == 200 and
      any(i['name'] == 'Seife' for i in body.get('items', [])), (status, body))

# tick it, then verify the checked state survives the round trip
status, body = api('GET', API + '/lists')
lists = body.get('lists', [])
mine = next((l for l in lists if l['id'] == list_id), None)
check('GET /lists contains new list', mine is not None, status)
if mine:
    items = mine['items']
    items[0]['checked'] = True
    status, body = api('PUT', f'{API}/lists/{list_id}/items', {'items': items})
    check('PUT /lists/{id}/items (checked persists)',
          status == 200 and body['items'][0].get('checked') is True, (status, body))

status, body = api('POST', f'{API}/lists/{list_id}/add-group', {'groupId': group_id})
check('POST /lists/{id}/add-group', status == 200 and
      any(i.get('fromGroup') == group_id for i in body.get('items', [])), (status, body))
history = body.get('groupHistory', [])
entry_id = history[-1]['entryId'] if history else ''

status, body = api('POST', f'{API}/lists/{list_id}/re-add', {'entryId': entry_id})
check('POST /lists/{id}/re-add', status == 200 and
      len(body.get('groupHistory', [])) == len(history) + 1, (status, body))

status, body = api('GET', API + '/lists')
mine = next((l for l in body.get('lists', []) if l['id'] == list_id), None)
if mine and len(mine['items']) >= 2:
    ids = [mine['items'][-1]['id'], mine['items'][0]['id']]  # swap last to front
    status, body = api('POST', f'{API}/lists/{list_id}/reorder', {'ids': ids})
    check('POST /lists/{id}/reorder', status == 200, (status, body))

# delete one item by id
if mine and mine['items']:
    item_id = mine['items'][0]['id']
    status, body = api('DELETE', f'{API}/lists/{list_id}/items/{item_id}')
    check('DELETE /lists/{id}/items/{itemId}', status == 200, (status, body))

# --- notes file: automatic export + automatic round-trip sync --------------
status, body = api('GET', API + '/settings')
resolved = body.get('resolved', {}) if isinstance(body, dict) else {}
export_folder = resolved.get('notesExportFolder') or ''
suffix = resolved.get('notesSuffix') or '.md'
check('GET /settings resolves the notes export folder',
      status == 200 and export_folder != '' and body.get('notesCategory'), (status, resolved))

# The resolved folder path is absolute inside the user's storage ('/admin/files/...');
# WebDAV wants the path relative to the files root. Spaces get percent-encoded.
rel_folder = export_folder
idx = rel_folder.find('/files/')
if idx != -1:
    rel_folder = rel_folder[idx + len('/files'):]
file_url = ('/remote.php/dav/files/admin'
            + urllib.parse.quote(rel_folder, safe='/')
            + '/' + urllib.parse.quote('Shopping - E2E Liste' + suffix))
status, raw = request('GET', file_url, headers={'requesttoken': TOKEN})
check('auto-export: markdown file exists in the Notes category folder',
      status == 200 and raw.startswith(b'# Shopping'), (status, raw[:120]))

# Round trip: tick item[0] in the file + append a new line, then GET /lists
# must fold both changes back into the list automatically.
status, body = api('GET', API + '/lists')
mine = next((l for l in body.get('lists', []) if l['id'] == list_id), None)
items = (mine or {}).get('items', [])
folded = False
if status == 200 and items and raw:
    it = items[0]
    text = (str(it.get('qty', '')) + ' ' + str(it.get('name', ''))).strip()
    if it.get('note'):
        text += ' (' + str(it['note']) + ')'
    doc = raw.decode()
    was_checked = ('- [x] ' + text) in doc
    marker = '- [x] ' + text if was_checked else '- [ ] ' + text
    flipped = '- [ ] ' + text if was_checked else '- [x] ' + text
    doc = doc.replace(marker, flipped, 1)
    doc += '\n## Sonstiges\n- [ ] E2E Neuling\n'
    status, _ = request('PUT', file_url, data=doc.encode(),
                        headers={'requesttoken': TOKEN})
    status, body = api('GET', API + '/lists')
    mine2 = next((l for l in body.get('lists', []) if l['id'] == list_id), None)
    items2 = (mine2 or {}).get('items', [])
    check_ok = any(i.get('name') == it.get('name') and bool(i.get('checked')) == (not was_checked)
                   for i in items2)
    check_new = any(i.get('name') == 'E2E Neuling' for i in items2)
    folded = check_ok and check_new
check('auto-sync: file edits fold back into the list on load', folded, (status, items[:1]))

# --- cookbook --------------------------------------------------------------
# Fixture: create /Rezepte (the localized default folder) with one schema.org
# recipe via WebDAV, then list + import it. Idempotent across runs.
RECIPE_DIR = '/remote.php/dav/files/admin/Rezepte/E2E-Rezept'
DAV_H = {'requesttoken': TOKEN}
status, _ = request('MKCOL', '/remote.php/dav/files/admin/Rezepte', headers=DAV_H)
check('WebDAV: recipe folder /Rezepte exists', status in (201, 204, 405), status)
status, _ = request('MKCOL', RECIPE_DIR, headers=DAV_H)
check('WebDAV: recipe subfolder created', status in (201, 204, 405), status)
status, _ = request('PUT', RECIPE_DIR + '/recipe.json', data={
    'name': 'E2E Apfelkuchen',
    'recipeIngredient': ['200 g Mehl', '4 Äpfel', '1 TL Zimt'],
    'recipeYield': '1 Kuchen',
}, headers={'requesttoken': TOKEN})
check('WebDAV: recipe.json written', status in (201, 204, 200), status)

status, body = api('GET', API + '/cookbook/recipes')
recipes = body.get('recipes', []) if isinstance(body, dict) else []
check('GET /cookbook/recipes', status == 200 and
      any(r['name'] == 'E2E Apfelkuchen' for r in recipes), (status, body))

e2e_recipe = next((r for r in recipes if r['name'] == 'E2E Apfelkuchen'), None)
if e2e_recipe:
    status, body = api('POST', API + '/cookbook/import', {'recipePath': e2e_recipe['path']})
    imported_group = body.get('id', '') if isinstance(body, dict) else ''
    check('POST /cookbook/import', status == 200 and imported_group and
          len(body.get('items', [])) == 3, (status, body))
    if imported_group:
        status, _ = api('DELETE', f'{API}/groups/{imported_group}')
        check('DELETE imported group (cleanup)', status == 200, status)
else:
    check('POST /cookbook/import', False, 'fixture recipe not listed')

# clean up the recipe fixture (file first, then the folder)
request('DELETE', RECIPE_DIR + '/recipe.json', headers=DAV_H)
request('DELETE', RECIPE_DIR, headers=DAV_H)

# --- settings --------------------------------------------------------------
status, body = api('GET', API + '/settings')
check('GET /settings', status == 200 and 'dataFolder' in body, (status, body))

status, body = api('PUT', API + '/settings', {
    'dataFolder': '', 'cookbookFolder': '', 'notesFolder': '', 'notesCategory': '',
    'exportGroupHeadings': True, 'exportUncheckedOnly': False,
})
check('PUT /settings', status == 200, (status, body))

# --- cleanup ----------------------------------------------------------------
status, _ = api('DELETE', f'{API}/groups/{group_id}')
check('DELETE /groups/{id} (cleanup)', status == 200, status)
status, _ = api('DELETE', f'{API}/lists/{list_id}')
check('DELETE /lists/{id} (cleanup)', status == 200, status)
status, _ = request('GET', file_url, headers={'requesttoken': TOKEN})
check('deleting the list removes its markdown file', status == 404, status)

print()
if failures:
    print(f'{len(failures)} FAILURE(S): ' + ', '.join(failures))
    sys.exit(1)
print('HTTP E2E: all checks passed')