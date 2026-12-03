#!/bin/sh
# Stellt den Anwendungsobjektspeicher und ein MinIO-Dienstkonto mit begrenzten
# Rechten bereit. Die Root-Zugangsdaten bleiben ausschließlich in diesem
# Initialisierungsschritt und im MinIO-Container; die Anwendung erhält ein
# eigenes Konto, das nur auf den konfigurierten Bucket zugreifen darf.
set -eu

minio_url="${MINIO_URL:-http://minio:9000}"
bucket="${AWS_BUCKET:?AWS_BUCKET muss gesetzt sein}"
app_key="${AWS_ACCESS_KEY_ID:?AWS_ACCESS_KEY_ID muss gesetzt sein}"
app_secret="${AWS_SECRET_ACCESS_KEY:?AWS_SECRET_ACCESS_KEY muss gesetzt sein}"
root_key="${MINIO_ROOT_USER:-$app_key}"
root_secret="${MINIO_ROOT_PASSWORD:-$app_secret}"
policy_name="${MINIO_APP_POLICY:-pfarrplaner-app}"

until mc alias set local "$minio_url" "$root_key" "$root_secret" >/dev/null 2>&1; do
    echo "Warte auf MinIO unter ${minio_url} ..." >&2
    sleep 2
done

mc mb --ignore-existing "local/${bucket}"

policy_file="$(mktemp)"
trap 'rm -f "$policy_file"' EXIT
cat >"$policy_file" <<EOF
{
  "Version": "2012-10-17",
  "Statement": [
    {
      "Effect": "Allow",
      "Action": ["s3:*"],
      "Resource": ["arn:aws:s3:::${bucket}", "arn:aws:s3:::${bucket}/*"]
    },
    {
      "Effect": "Allow",
      "Action": ["s3:ListAllMyBuckets"],
      "Resource": ["arn:aws:s3:::*"]
    }
  ]
}
EOF

if mc admin policy info local "$policy_name" >/dev/null 2>&1; then
    mc admin policy update local "$policy_name" "$policy_file" >/dev/null 2>&1 \
        || mc admin policy create local "$policy_name" "$policy_file" >/dev/null
else
    mc admin policy create local "$policy_name" "$policy_file" >/dev/null
fi

if mc admin user info local "$app_key" >/dev/null 2>&1; then
    mc admin user remove local "$app_key" >/dev/null
fi
mc admin user add local "$app_key" "$app_secret" >/dev/null
mc admin policy attach local "$policy_name" --user "$app_key" >/dev/null

echo "MinIO-Dienstkonto für ${bucket} bereitgestellt."
