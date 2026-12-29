---
title: Upgrading to RelaRiC 2.0.0
category: Getting started
order: 13
tags: upgrade, 2.0.0, shop, orders, removed
---

# Upgrading to RelaRiC 2.0.0

RelaRiC 2.0.0 upgrades a 1.10 installation in place: the usual deploy runs its database changes. This page lists what an institution sees change.

## The shop is removed

The shop module (orders, the cart and PayFast payment) was deprecated in 1.10.5 and is removed in 2.0.0, because taking payment is not an archive's work. After the upgrade there is no cart, no **Add to cart** on a record's page, no **My orders**, and no **Orders** or **Shop settings** under Research.

**Past orders are kept.** Before the shop's tables are removed, the upgrade writes every order the installation took, with its lines and payments, to a file on the server:

`storage/app/shop-archive/orders-<date and time>.json`

The file is grouped by institution. Each order keeps its reference, status, amounts, currency, the customer's name, e-mail, telephone and addresses, notes and dates, its lines (record, product, quantity and price) and every payment notification with its outcome. It holds personal information: keep it, or delete it, under your institution's retention rules, as you would the orders themselves. Only the web server's group can read it.

What is not kept: carts not yet ordered, download links (they expire anyway), the price list, and the shop's settings, which include the PayFast merchant key and passphrase. If you sold through PayFast, close or rotate that account's keys on PayFast's side.

An installation that never switched the shop on has no orders, and no file is written.

**Reproductions are not affected.** Researchers still ask for copies, staff still price them, ask for payment, record it and deliver the copies, as described under [Reproductions](reproduction-requests). Their amounts are now always in the institution's currency (Settings), which is what they used before unless the shop had its own.

**Remove `shop` from `RELARIC_MODULES`** in the environment file after the upgrade. A name RelaRiC does not know is ignored, so leaving it does no harm.

## Lenses, intake and offline catalogues are always on

These three were Preview modules until 2.0.0. They are now part of every installation, so **Manage, Lenses**, **Intake** and the offline catalogues appear in the menus even where `RELARIC_MODULES` did not name them. Nothing new happens by itself: no lens exists until someone makes one, no folder is watched until an administrator adds it, and no offline catalogue is built until someone asks for one. The names `lenses`, `intake` and `offline-catalogues` can stay in `RELARIC_MODULES` or be removed; they are ignored.
