FROM ghcr.io/golithus/mc:latest@sha256:dde55ccc0bc9e65dc582c8e652d652eea1438c6e60d774524f4da15d7b26a900 AS mc

FROM docker.io/library/alpine:3.22@sha256:49340b346798875b5592e5d420241f2f9cfba5f47e62ebb1446a1b34734e898f

RUN apk add --no-cache ca-certificates \
  && apk upgrade --no-cache
COPY --from=mc /usr/bin/mc /usr/local/bin/mc

ENTRYPOINT ["/bin/sh", "-lc"]
