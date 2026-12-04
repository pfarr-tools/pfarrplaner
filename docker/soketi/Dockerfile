# Soketi 1.6.1 ist die letzte Upstream-Version. Die Anwendung wird auf einem
# unterstützten Node.js-22-Basisimage gebaut; package.json hebt verwundbare
# transitive Abhängigkeiten per npm-overrides an, ohne das Protokoll zu ändern.
FROM docker.io/library/node:22-trixie-slim@sha256:f0960f8dc047f358e3fb428f36ccba21732194fa5f0cac849f401e63e62fb9e6

RUN apt-get update \
  && apt-get install -y --no-install-recommends ca-certificates git python3 make g++ \
  && apt-get upgrade -y \
  && rm -rf /var/lib/apt/lists/*

WORKDIR /app
COPY docker/soketi/package.json docker/soketi/package-lock.json /app/
COPY docker/soketi/entrypoint.sh /usr/local/bin/pfarrplaner-soketi-entrypoint
RUN chmod 0755 /usr/local/bin/pfarrplaner-soketi-entrypoint \
  && npm ci --omit=dev \
  && apt-get purge -y python3 make g++ git \
  && apt-get autoremove -y --purge \
  && npm cache clean --force

EXPOSE 6001
ENTRYPOINT ["/usr/local/bin/pfarrplaner-soketi-entrypoint"]
