# StockR API

StockR has a small JSON API for keeping another system's parts and stock in
step with StockR. It was written for MaintainDC, a maintenance system, which
is why the routes carry its name, but any system can use it.

The API covers general items only. Cables and optics are not included.

## Turning it on

The API is off until you set a key. In `.env`:

```dotenv
STOCKR_MAINTAINDC_KEY=      # openssl rand -hex 32
STOCKR_MAINTAINDC_USER=     # email of an active StockR user
```

Then run `php artisan optimize`. Every stock change made through the API is
recorded under `STOCKR_MAINTAINDC_USER`, so the Movement Log says who it was.
A good choice is a dedicated user such as "MaintainDC".

## Requests

- Base URL: `https://your-stockr/api/maintaindc/v1`
- Send the key as a bearer token: `Authorization: Bearer <key>`
- Send and accept JSON: `Accept: application/json`
- Limit: 240 requests a minute

| Status | Meaning |
| --- | --- |
| 401 | Wrong or missing key |
| 422 | The request failed validation. The body lists the problems in `errors` |
| 429 | Too many requests |
| 503 | The API is turned off, or `STOCKR_MAINTAINDC_USER` is not an active user |

## Endpoints

### `GET /status`

Sites, the places each one takes stock into, and the id of the newest
movement. Call it before a sync.

```json
{
  "sites": [
    {
      "id": 1,
      "name": "Northgate DC",
      "places": [
        { "token": "room-2", "label": "Hall A" },
        { "token": "shelf-4", "label": "Hall A › A-04" },
        { "token": "container-9", "label": "Hall A › A-04 › BIN-1" }
      ]
    }
  ],
  "latestMovementId": 1832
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
      "stock": [ { "siteId": 1, "onHand": 176 } ]
    }
  ],
  "nextPage": 2
}
```

`nextPage` is `null` on the last page.

### `POST /items`

Creates an item. Returns `201` with the item.

| Field | |
| --- | --- |
| `name` | Required |
| `sku` | Optional and must be unique. Left out, StockR generates the next SKU |
| `description` | Optional |

### `PATCH /items/{id}`

Changes an item's `name` and `description`. Other fields are kept in StockR.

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

### `POST /movements`

Books stock in (positive quantity) or out (negative quantity), exactly as
Check in and Check out do in the app.

| Field | |
| --- | --- |
| `externalKey` | Required. Your own id for this change, up to 64 characters. Sending the same key again returns the movement already made instead of booking it twice |
| `itemId` | Required |
| `siteId` | Required |
| `quantity` | Required, not zero. Positive checks in, negative checks out |
| `place` | For check in: a place token from `/status`. Left out, stock goes to the place holding the most of that item at the site |
| `reference` | Optional, shown in the Movement Log. Defaults to `MaintainDC` |
| `note` | Optional |

Returns `201` with the new movement, or `200` with the existing one when the
`externalKey` was seen before. Taking out more than the site holds returns
`422`.

## Example

```bash
curl -s https://stock.example.com/api/maintaindc/v1/movements \
  -H "Authorization: Bearer $STOCKR_KEY" \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -d '{"externalKey":"job-4411-line-1","itemId":10,"siteId":1,"quantity":-2,"reference":"Job 4411"}'
```
