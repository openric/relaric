---
title: Places
category: Describing
order: 46
routes: places.*
---

# Places

A place (`rico:Place`) is one entity with all its names, its coordinates, the places it lies in, and its identifiers in gazetteers.

## Names through time

A place keeps every name it has had, each with the dates it was used (`rico:usedFromDate`, `rico:usedToDate`). Besides the authorised and parallel forms, a name can be typed as an **official**, **local**, **colonial** or **Indigenous** form. A search finds the place by any of its names.

Where a record is linked to a place, the record's page shows the name the place had at the record's date, when it differs from the name it goes by today: a letter of 1950 linked to Harare reads *Harare (then called Salisbury)*. This needs the old name to carry its dates of use and the record to carry a date.

## Lying in another place

**Change the place it lies in** moves a place within the hierarchy. A former containment is kept as a relation with its dates, so a district that moved between provinces shows both.

## Finding it in a gazetteer

**Find in a gazetteer (GeoNames, Wikidata)** looks the place up by its name, or by a name you type, in the gazetteers the institution has switched on in Settings. Choose the match that is this place: its address is kept as the place's gazetteer identifier, and its coordinates are used if the place has none. Where each came from, when it was retrieved and under what licence is kept beside it. Nothing is kept until you choose, and the match is looked up again when you do.
