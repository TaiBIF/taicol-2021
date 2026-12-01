#!/usr/bin/env bash
# 匯出測試 DB 用的 schema / 對照表。在伺服器上執行（本機用 ssh 餵進去），SQL 輸出到 stdout。
# 用 mysql:8.0 臨時容器、借用 app 容器的網路（含 /etc/hosts），連線路徑與帳號權限和 app 完全相同，
# 所以 MySQL 裝在主機上（正式站）或在容器裡（測試站）都適用。只讀取，不改任何資料。
#
# 用法（本機 repo 根目錄）：
#   ssh <主機> bash -s <version|schema|lookup> <專案目錄> <app 容器> < tests/fixtures/dump-db.sh > 輸出.sql
set -euo pipefail
MODE=$1; DIR=$2; APP=$3
LOOKUP_TABLES="ranks nomenclatures nomenclature_rank countries"

[ -f "$DIR/.env" ] || { echo "找不到 $DIR/.env（遠端路徑請用 '\$HOME/...'，不要用 ~）" >&2; exit 1; }

# 只取 DB_ 開頭的設定，用 shell 解析（可處理引號與行尾註解）
eval "$(grep -E '^DB_(HOST|PORT|DATABASE|USERNAME|PASSWORD)=' "$DIR/.env")"
export DB_HOST DB_PORT DB_DATABASE DB_USERNAME DB_PASSWORD

# 優先沿用主機上已有的 mysql image（例如測試站 DB 容器的 image），避免另外下載；都沒有才用 mysql:8.0
IMAGE=${MYSQL_IMAGE:-$(docker ps --format '{{.Image}}' | grep -m1 -E '^mysql:8' || true)}
IMAGE=${IMAGE:-mysql:8.0}
echo "使用 image：$IMAGE" >&2

docker run --rm --network "container:$APP" \
  -e DB_HOST -e DB_PORT -e DB_DATABASE -e DB_USERNAME -e DB_PASSWORD \
  -e MODE="$MODE" -e LOOKUP_TABLES="$LOOKUP_TABLES" \
  "$IMAGE" sh -c '
  export MYSQL_PWD="$DB_PASSWORD"
  C="-h $DB_HOST -P ${DB_PORT:-3306} -u $DB_USERNAME"
  O="--single-transaction --no-tablespaces --set-gtid-purged=OFF --column-statistics=0 --skip-comments"
  case "$MODE" in
    version) mysql $C -N -e "SELECT VERSION()" ;;
    schema)  mysqldump $C $O --no-data --routines --triggers "$DB_DATABASE" ;;
    lookup)  mysqldump $C $O --no-create-info --skip-triggers "$DB_DATABASE" $LOOKUP_TABLES ;;
    *) echo "MODE 只能是 version / schema / lookup" >&2; exit 1 ;;
  esac' | sed -E -e 's/ AUTO_INCREMENT=[0-9]+//' -e 's/DEFINER=`[^`]+`@`[^`]+`//g'
