---
title: Installing RelaRiC
category: Getting started
order: 12
tags: install, installation, server, docker, requirements, setup
---

# Installing RelaRiC

RelaRiC is open source, under the GNU AGPL, and anyone may install it. This guide is for the person who looks after the server. To look around first, use the [demonstration](https://demo.relaric.com/discover): nothing needs installing for that.

There are three ways to install it. All three give the same RelaRiC.

| Way | Choose it when |
|---|---|
| One command on a server | The archive has an Ubuntu 24.04 server of its own for RelaRiC |
| Docker | You want to try it, or you already run your software in containers |
| By hand, step by step | The server has its own rules, or you want to see each step |

## What you need

- A server with Ubuntu 24.04, and an account on it that may use `sudo`. For Docker, any machine that runs Docker with Compose.
- A web address for the archive's catalogue, such as `archives.example.org`, pointing to the server.
- A mail server RelaRiC may send through, for notices.
- Space for your files, and a place away from the server for backups.

The installer adds the rest: PHP 8.3, PostgreSQL 16, nginx and the tools that read images, documents, sound and video.

## Choose the address first

Every record, person and place gets a permanent identifier that starts with the archive's web address. It is set once, when you install. Choose an address on a domain the archive will keep.

## On a server, with one command

Copy these lines, and put in your own address, institution, name and e-mail:

```
sudo mkdir -p /usr/share/nginx/openric-workspace-live
sudo chown "$USER": /usr/share/nginx/openric-workspace-live
git clone https://github.com/openric/relaric.git /usr/share/nginx/openric-workspace-live
cd /usr/share/nginx/openric-workspace-live
sudo bin/install --domain=archives.example.org --institution="Riverside Archives" \
    --admin-name="Your Name" --admin-email=you@example.org --https
```

The installer takes the newest release and sets everything up, with a certificate for https. It shows the administrator's password once, so write it down. If it stops, run the same command again: it skips what is already done.

Add `--demo` to load practice records, only on an installation that will not hold real ones. `bin/install --help` lists every option.

## In Docker

```
git clone https://github.com/openric/relaric.git && cd relaric
git checkout "$(git tag --sort=-v:refname | head -1)"
cp docker/.env.docker.example docker/.env.docker
```

Open `docker/.env.docker`. Set the three passwords marked `CHANGEME_`, then the institution, its address and its administrator. Then start it:

```
docker compose -f docker/docker-compose.yml --env-file docker/.env.docker up -d --build
```

The first start takes a while. When it is ready, sign in at `http://localhost:8090/sign-in`. For use by others, put a proxy with https in front of it: the [Docker guide](https://github.com/openric/relaric/blob/main/docker/README.md) says how, and what the containers leave out.

## By hand

The [full installation guide](https://github.com/openric/relaric/blob/main/INSTALL.md) gives every step, every setting and the optional parts, such as the SPARQL endpoint and search by meaning.

## Check that it works

1. Open your address followed by `/sign-in`, and sign in as the administrator.
2. Add a unit of description and upload an image. Its thumbnail appears after a minute or two.
3. Open **Admin**, **Operations**. It should show no problem.

## Before you enter real records

- **Set up backups, and test one.** `bin/backup` saves the database, the files, the signing key and the settings together. Copy each backup away from the server, and restore one to prove that it works. See [restoring](https://github.com/openric/relaric/blob/main/deploy/runbooks/restoring.md).
- **Keep the audit signing key safe.** It is made when you install and cannot be replaced. The backup contains it.
- **Follow the releases.** They are listed on [GitHub](https://github.com/openric/relaric/releases), and [updating](https://github.com/openric/relaric/blob/main/deploy/runbooks/updating.md) explains how to take one.

## Help with installing

Ask on [openric.org](https://openric.org/ask/). Please leave passwords and keys out of your question.

Once RelaRiC is running, go on to [Getting started with RelaRiC](/help/article/core-user-guide).
