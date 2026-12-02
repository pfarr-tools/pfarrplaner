FROM docker.io/library/alpine:3.22@sha256:49340b346798875b5592e5d420241f2f9cfba5f47e62ebb1446a1b34734e898f

RUN apk add --no-cache vsftpd ca-certificates \
  && apk upgrade --no-cache \
  && mkdir -p /home/vsftpd

COPY docker/ftp/entrypoint.sh /usr/local/bin/ftp-entrypoint
RUN chmod 0755 /usr/local/bin/ftp-entrypoint

EXPOSE 20 21

ENTRYPOINT ["/usr/local/bin/ftp-entrypoint"]
