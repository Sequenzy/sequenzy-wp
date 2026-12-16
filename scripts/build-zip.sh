#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
VERSION="1.0.0"
SLUG="sequenzy"
OUT_ZIP="${ROOT_DIR}/sequenzy-wp-${VERSION}.zip"
STAGE_DIR="$(mktemp -d)"

cleanup() {
  rm -rf "${STAGE_DIR}"
}
trap cleanup EXIT

mkdir -p "${STAGE_DIR}/${SLUG}/includes"

cp "${ROOT_DIR}/sequenzy.php" "${STAGE_DIR}/${SLUG}/"
cp "${ROOT_DIR}/uninstall.php" "${STAGE_DIR}/${SLUG}/"
cp "${ROOT_DIR}/readme.txt" "${STAGE_DIR}/${SLUG}/"
cp "${ROOT_DIR}/LICENSE" "${STAGE_DIR}/${SLUG}/"
cp "${ROOT_DIR}/includes/"*.php "${STAGE_DIR}/${SLUG}/includes/"

rm -f "${OUT_ZIP}"
(cd "${STAGE_DIR}" && zip -r -9 "${OUT_ZIP}" "${SLUG}")

echo "Built ${OUT_ZIP}"
unzip -l "${OUT_ZIP}"
