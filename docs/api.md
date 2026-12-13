# StockR API

StockR has a JSON API for other systems, such as a maintenance or ticketing
system, to read items and stock and to book stock in and out.

The API covers general items only. Cables and optics are not included.

## Keys

An admin makes a key for each system on the **API keys** page (Admin › API
keys) and sets each permission to Allow or Deny. Anything not allowed is
refused. The key is shown once, when it is made; StockR keeps only a hash of
it, so a lost key is deleted and replaced. Deleting a key stops it at once.

| Permission | Lets the key |
| --- | --- |
| `sites:read` | Read sites and their places (`GET /sites`) |
| `items:read` | Read items, their stock and tags (`GET /items`, `GET /items/{id}`, `GET /tags`) |
| `items:write` | Create and change items (`POST /items`, `PATCH /items/{id}`) |
| `movements:read` | Read the Movement Log (`GET /movements`) |
| `movements:write` | Check stock in and out (`POST /movements`) |
| `reservations:read` | Read reservations (`GET /reservations`) |
| `reservations:write` | Reserve stock and remove reservations (`POST /reservations`, `DELETE /reservations/{id}`) |

Stock changes and items made with a key are recorded under the key's name
with "(API)" after it, for example "Parts sync (API)", so the Movement Log
shows which system made them.

## Requests

- Base URL: `https://your-stockr/api/v1`
- Send the key as a bearer token: `Authorization: Bearer <key>`
- Send and accept JSON: `Accept: application/json`
- Limit: 240 requests a minute per key

| Status | Meaning |
| --- | --- |
| 401 | Wrong, missing or deleted key |
| 403 | The key is not allowed this. The body names the `permission` it needs |
| 422 | The request failed validation. The body lists the problems in `errors` |
| 429 | Too many requests |

## Endpoints

### `GET /status`

Checks a key. Needs no permission. `latestMovementId` is `null` unless the key
may read movements.

```json
{
  "version": "1.2.0",
  "key": {
    "name": "Parts sync",
    "permissions": {
      "sites:read": true,
      "items:read": true,
      "items:write": false,
      "movements:read": true,
      "movements:write": true
    }
  },
  "latestMovementId": 1832
}
```

### `GET /sites`

Sites and the places each one takes stock into.

```json
{
  "data": [
    {
      "id": 1,
      "name": "Northgate DC",
      "isMobile": false,
      "places": [
        { "token": "room-2", "label": "Hall A" },
        { "token": "shelf-4", "label": "Hall A › A-04" },
        { "token": "container-9", "label": "Hall A › A-04 › BIN-1" }
      ]
    }
  ]
}
```

A mobile site, such as a van, has one place: `loose`.

### `GET /items`

Items, 100 a page, with stock at each site.

| Query | |
| --- | --- |
| `page` | Page number, from 1 |
| `updatedSince` | Only items changed at or after this date and time (ISO 8601) |

```json
{
  "data": [
    {
      "id": 10,
      "sku": "MNT-B1U-TL",
      "name": "1U blanking panel, toolless",
      "description": "Toolless 1U blanking panel, black.",
      "updatedAt": "2026-12-05T22:36:00+00:00",
      "stock": [ { "siteId": 1, "onHand": 176, "reserved": 20, "free": 156 } ],
      "tags": [ { "id": 3, "name": "Spares only", "colour": "amber", "icon": "flag" } ]
    }
  ],
  "nextPage": 2
}
```

`nextPage` is `null` on the last page.

`onHand` is everything at the site; `reserved` is held by reservations and
`free` is what can be checked out. `tags` is left out when tags are turned
off (`STOCKR_TAGS=false`).

### `GET /items/{id}`

One item, in the same shape.

### `GET /tags`

Every tag, by name, for setting tags on items by id. Returns `404` when tags
are turned off.

```json
{ "data": [ { "id": 3, "name": "Spares only", "colour": "amber", "icon": "flag" } ] }
```

### `POST /items`

Creates an item. Returns `201` with the item.

| Field | |
| --- | --- |
| `name` | Required |
| `sku` | Optional and must be unique. Left out, StockR generates the next SKU |
| `description` | Optional |
| `tags` | Optional. Tag ids from `GET /tags` |

### `PATCH /items/{id}`

Changes an item's `name`, `description` and `tags`. Sending `tags` replaces
the item's tags; `[]` removes them all. Other fields are kept in StockR.
Changing tags counts as a change to the item, so it shows in `updatedSince`.

### `GET /movements`

Stock movements in id order, for following changes made in StockR.

| Query | |
| --- | --- |
| `after` | Only movements with a higher id |
| `limit` | 1 to 500, default 200 |

```json
{
  "data": [
    {
      "id": 1833,
      "itemId": 10,
      "siteId": 1,
      "type": "In",
      "quantity": 60,
      "onHandAfter": 176,
      "userName": "Alex Morgan",
      "reference": "Rittal delivery",
      "note": null,
      "externalKey": null,
      "createdAt": "2026-12-05T22:36:00+00:00"
    }
  ],
  "hasMore": false
}
```

`userName` is the person who made the change, or the key's name with
"(API)" after it for changes made through the API.

### `POST /movements`

Books stock in (positive quantity) or out (negative quantity), exactly as
Check in and Check out do in the app.

| Field | |
| --- | --- |
| `externalKey` | Required. Your own id for this change, up to 64 characters. Sending the same key again returns the movement already made instead of booking it twice |
| `itemId` | Required |
| `siteId` | Required |
| `quantity` | Required, not zero. Positive checks in, negative checks out |
| `place` | For check in: a place token from `/sites`. Left out, stock goes to the place holding the most of that item at the site |
| `reference` | Optional, shown in the Movement Log |
| `note` | Optional |

Returns `201` with the new movement, or `200` with the existing one when the
`externalKey` was seen before. Taking out more than the site holds, or more
than is free of reservations, returns `422`.

### `GET /reservations`

Stock held back at a site. It stays in stock, but checking it out or moving it
to another site is refused until the reservation is removed.

| Query | |
| --- | --- |
| `itemId` | Only this item |
| `siteId` | Only this site |

```json
{
  "data": [
    {
      "id": 7,
      "itemId": 10,
      "siteId": 1,
      "quantity": 20,
      "note": "Rack C build, job 4411",
      "userName": "Parts sync (API)",
      "createdAt": "2026-12-13T10:15:00+00:00"
    }
  ]
}
```

### `POST /reservations`

Reserves stock. Returns `201` with the reservation, or `422` when the site does
not have that many free.

| Field | |
| --- | --- |
| `itemId` | Required |
| `siteId` | Required |
| `quantity` | Required, 1 or more, up to what is free |
| `note` | Optional, up to 500 characters. Shown on the item page |

### `DELETE /reservations/{id}`

Removes a reservation, so the stock is free again. Returns `204`.

## Example

```bash
curl -s https://stock.example.com/api/v1/movements \
  -H "Authorization: Bearer $STOCKR_KEY" \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -d '{"externalKey":"job-4411-line-1","itemId":10,"siteId":1,"quantity":-2,"reference":"Job 4411"}'
```
