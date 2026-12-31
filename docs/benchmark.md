# Benchmark

Rapira `0.12.0` served an authenticated Yii orders page on 31 December 2026, 01:24–03:01 (Chile, UTC−3). A client on the
same machine sent 19, 48 or 120 requests/s. The test measured latency and resource use at those fixed rates. Maximum
throughput remains unknown.

## Results

Across 95 admitted runs, the current releases handled 89,760 requests and the previous releases handled 89,190. All
178,950 responses passed validation. In each of the 16 classic runs at 120 requests/s, one response arrived 0.911 to
2.252 ms after the cutoff. Latency and CPU time include these responses. Completed/s excludes them.

The [window CSV](benchmark-windows.csv) lists every admitted run with its UTC start time, release versions, counts,
latencies and resource measurements. We calculated the median of each metric across runs. The latency and resource
tables include all admitted runs. The comparisons use only complete pairs.

### Latency

Times are in milliseconds from the scheduled send to the response callback, including any delay in the local client. We
used the nearest rank within each run. The p95 range shows the lowest and highest run p95. Completed/s counts valid
responses that arrived before the 30-second cutoff, divided by the total measured seconds for that row.

#### Current releases of the adapter (`0.2.0`) and PSR Bridge (`0.7.0`)

| Target/s | Yii          | Mode    | Runs | Completed/s |   p50 |         p95 (range) |   p99 |
| -------: | ------------ | ------- | ---: | ----------: | ----: | ------------------: | ----: |
|       19 | `2.0.56`     | Classic |    4 |      19.000 |  9.42 | 10.53 (10.42–10.93) | 11.91 |
|       19 | `2.0.56`     | Worker  |    4 |      19.000 |  2.36 |    3.40 (3.29–3.45) |  3.65 |
|       19 | `22.0.x-dev` | Classic |    4 |      19.000 |  9.32 |  10.17 (9.95–10.33) | 11.31 |
|       19 | `22.0.x-dev` | Worker  |    4 |      19.000 |  2.35 |    3.36 (3.32–3.40) |  3.55 |
|       48 | `2.0.56`     | Classic |    4 |      48.000 |  9.11 |   9.79 (9.59–10.00) | 10.77 |
|       48 | `2.0.56`     | Worker  |    4 |      48.000 |  2.17 |    2.46 (2.44–2.52) |  3.29 |
|       48 | `22.0.x-dev` | Classic |    4 |      48.000 |  8.98 |    9.57 (9.36–9.72) | 10.65 |
|       48 | `22.0.x-dev` | Worker  |    4 |      48.000 |  2.15 |    2.44 (2.42–2.49) |  3.21 |
|      120 | `2.0.56`     | Classic |    4 |     119.967 | 10.20 | 10.77 (10.69–10.99) | 12.82 |
|      120 | `2.0.56`     | Worker  |    4 |     120.000 |  1.92 |    2.11 (2.04–2.14) |  3.36 |
|      120 | `22.0.x-dev` | Classic |    4 |     119.967 | 10.07 | 10.62 (10.59–10.66) | 12.59 |
|      120 | `22.0.x-dev` | Worker  |    4 |     120.000 |  1.92 |    2.10 (2.05–2.17) |  3.55 |

#### Previous releases of the adapter (`0.1.3`) and PSR Bridge (`0.6.2`)

| Target/s | Yii          | Mode    | Runs | Completed/s |   p50 |         p95 (range) |   p99 |
| -------: | ------------ | ------- | ---: | ----------: | ----: | ------------------: | ----: |
|       19 | `2.0.56`     | Classic |    4 |      19.000 |  9.40 | 10.31 (10.14–10.53) | 11.44 |
|       19 | `2.0.56`     | Worker  |    3 |      19.000 |  2.35 |    3.29 (2.76–3.37) |  3.62 |
|       19 | `22.0.x-dev` | Classic |    4 |      19.000 |  9.32 | 10.10 (10.00–10.25) | 11.12 |
|       19 | `22.0.x-dev` | Worker  |    4 |      19.000 |  2.36 |    3.40 (3.38–3.41) |  3.62 |
|       48 | `2.0.56`     | Classic |    4 |      48.000 |  9.08 |    9.62 (9.48–9.84) | 10.46 |
|       48 | `2.0.56`     | Worker  |    4 |      48.000 |  2.16 |    2.43 (2.42–2.47) |  3.28 |
|       48 | `22.0.x-dev` | Classic |    4 |      48.000 |  9.00 |    9.51 (9.48–9.85) | 10.38 |
|       48 | `22.0.x-dev` | Worker  |    4 |      48.000 |  2.15 |    2.44 (2.42–2.46) |  3.24 |
|      120 | `2.0.56`     | Classic |    4 |     119.967 | 10.18 | 10.88 (10.77–10.93) | 12.93 |
|      120 | `2.0.56`     | Worker  |    4 |     120.000 |  1.92 |    2.05 (2.03–2.07) |  3.52 |
|      120 | `22.0.x-dev` | Classic |    4 |     119.967 | 10.09 | 10.60 (10.56–10.67) | 12.51 |
|      120 | `22.0.x-dev` | Worker  |    4 |     120.000 |  1.93 |    2.12 (2.04–2.18) |  2.95 |

The CSV also reports latency from actual dispatch (`observed_*`) and the gap between scheduled and actual dispatch
(`lag_*`). The largest p99 dispatch lag was 0.836 ms. The longest individual delay was 1.033 ms.

### CPU and memory

Server, PostgreSQL and Valkey show microseconds of CPU time per validated response. Server includes Rapira and PHP. PSS
divides shared memory among processes. RSS counts each shared page in every process that maps it. Both figures cover the
server and use MiB. The last two columns show millions of user-mode cycles and instructions per response for the same
processes. The CSV includes memory and counters for the other services and the client.

#### Current releases, CPU and memory

| Target/s | Yii          | Mode    | Server | PostgreSQL | Valkey |   PSS / RSS | Cycles (M) | Instr. (M) |
| -------: | ------------ | ------- | -----: | ---------: | -----: | ----------: | ---------: | ---------: |
|       19 | `2.0.56`     | Classic |   5235 |       4830 |    354 | 75.0 / 78.1 |      16.16 |      32.21 |
|       19 | `2.0.56`     | Worker  |   1232 |        607 |    289 | 77.1 / 80.3 |       2.86 |       1.91 |
|       19 | `22.0.x-dev` | Classic |   5117 |       4788 |    354 | 74.8 / 78.1 |      15.79 |      31.72 |
|       19 | `22.0.x-dev` | Worker  |   1221 |        605 |    287 | 77.1 / 80.3 |       2.83 |       1.92 |
|       48 | `2.0.56`     | Classic |   5122 |       4657 |    299 | 75.0 / 78.2 |      15.89 |      32.21 |
|       48 | `2.0.56`     | Worker  |   1069 |        509 |    216 | 77.6 / 80.7 |       2.40 |       1.93 |
|       48 | `22.0.x-dev` | Classic |   5002 |       4678 |    296 | 75.0 / 78.2 |      15.48 |      31.72 |
|       48 | `22.0.x-dev` | Worker  |   1074 |        505 |    217 | 76.4 / 79.6 |       2.42 |       1.96 |
|      120 | `2.0.56`     | Classic |   5228 |       4539 |    269 | 75.1 / 78.3 |      15.95 |      32.21 |
|      120 | `2.0.56`     | Worker  |   1024 |        436 |    194 | 75.2 / 78.5 |       2.28 |       1.94 |
|      120 | `22.0.x-dev` | Classic |   5107 |       4567 |    268 | 75.1 / 78.3 |      15.52 |      31.73 |
|      120 | `22.0.x-dev` | Worker  |   1024 |        437 |    195 | 76.9 / 80.2 |       2.29 |       1.95 |

#### Previous releases, CPU and memory

| Target/s | Yii          | Mode    | Server | PostgreSQL | Valkey |   PSS / RSS | Cycles (M) | Instr. (M) |
| -------: | ------------ | ------- | -----: | ---------: | -----: | ----------: | ---------: | ---------: |
|       19 | `2.0.56`     | Classic |   5217 |       4803 |    355 | 75.0 / 78.3 |      16.10 |      32.12 |
|       19 | `2.0.56`     | Worker  |   1202 |        600 |    285 | 77.2 / 80.5 |       2.77 |       1.91 |
|       19 | `22.0.x-dev` | Classic |   5116 |       4825 |    353 | 75.0 / 78.2 |      15.76 |      31.72 |
|       19 | `22.0.x-dev` | Worker  |   1218 |        602 |    288 | 77.3 / 80.5 |       2.81 |       1.92 |
|       48 | `2.0.56`     | Classic |   5110 |       4666 |    294 | 74.9 / 78.1 |      15.85 |      32.12 |
|       48 | `2.0.56`     | Worker  |   1074 |        508 |    215 | 76.8 / 80.0 |       2.41 |       1.93 |
|       48 | `22.0.x-dev` | Classic |   5007 |       4667 |    296 | 74.6 / 77.9 |      15.48 |      31.72 |
|       48 | `22.0.x-dev` | Worker  |   1077 |        501 |    217 | 76.9 / 80.2 |       2.42 |       1.96 |
|      120 | `2.0.56`     | Classic |   5229 |       4572 |    269 | 75.1 / 78.3 |      15.95 |      32.12 |
|      120 | `2.0.56`     | Worker  |   1021 |        436 |    194 | 76.0 / 79.1 |       2.28 |       1.95 |
|      120 | `22.0.x-dev` | Classic |   5122 |       4549 |    268 | 75.2 / 78.4 |      15.55 |      31.72 |
|      120 | `22.0.x-dev` | Worker  |   1024 |        433 |    194 | 77.0 / 80.2 |       2.29 |       1.94 |

### Worker versus classic

For adapter `0.2.0` with PSR Bridge `0.7.0`, we matched each worker run with the classic run for the same Yii version,
rate and block. Each change is the median of `100 × (worker / classic − 1)`. A negative value means worker mode used
less time or memory. The CPU range covers the individual paired changes. Both modes ran the same SQL. Worker mode could
reuse the database connection between requests, while classic mode opened a connection for each request.

| Target/s | Yii          | Pairs |  Δ p50 |  Δ p95 |  Δ p99 |             Δ CPU (range) | Δ PSS |
| -------: | ------------ | ----: | -----: | -----: | -----: | ------------------------: | ----: |
|       19 | `2.0.56`     |     4 | -75.0% | -68.1% | -69.5% | -76.6% (-76.7% to -75.9%) | +3.0% |
|       19 | `22.0.x-dev` |     4 | -74.8% | -67.1% | -68.7% | -76.2% (-76.6% to -75.9%) | +3.0% |
|       48 | `2.0.56`     |     4 | -76.1% | -74.7% | -70.6% | -79.1% (-79.3% to -79.0%) | +3.2% |
|       48 | `22.0.x-dev` |     4 | -76.1% | -74.4% | -69.7% | -78.5% (-78.7% to -78.4%) | +1.9% |
|      120 | `2.0.56`     |     4 | -81.2% | -80.6% | -73.7% | -80.5% (-80.6% to -80.3%) | +0.1% |
|      120 | `22.0.x-dev` |     4 | -80.9% | -80.2% | -71.9% | -79.9% (-80.1% to -79.9%) | +2.5% |

### Release comparison

We ran adapter `0.2.0` with PSR Bridge `0.7.0` and adapter `0.1.3` with PSR Bridge `0.6.2` in the same session. All
other installed packages matched within each Yii version. The adapter and PSR Bridge changed together, so the results
cannot isolate either package's contribution.

We matched runs by Yii version, mode, rate and block. Each change is the median of `100 × (current / previous − 1)` over
those pairs. Negative values mean lower latency, less CPU time or fewer instructions. The CPU range spans the individual
paired changes.

| Target/s | Yii          | Mode    | Pairs | Δ p50 | Δ p95 |  Δ p99 |          Δ CPU (range) | Δ instructions |
| -------: | ------------ | ------- | ----: | ----: | ----: | -----: | ---------------------: | -------------: |
|       19 | `2.0.56`     | Classic |     4 | +0.2% | +2.1% |  +4.2% | +0.2% (-0.6% to +1.9%) |          +0.3% |
|       19 | `2.0.56`     | Worker  |     3 | -0.2% | +3.4% |  +0.4% | +1.6% (+0.9% to +6.4%) |          -0.1% |
|       19 | `22.0.x-dev` | Classic |     4 | -0.2% | +1.2% |  +0.3% |  0.0% (-1.1% to +1.4%) |           0.0% |
|       19 | `22.0.x-dev` | Worker  |     4 | -0.3% | -1.4% |  -1.8% | +0.1% (-1.0% to +1.6%) |          -0.1% |
|       48 | `2.0.56`     | Classic |     4 | +0.3% | +0.8% |  +3.9% | +0.2% (-0.3% to +1.2%) |          +0.3% |
|       48 | `2.0.56`     | Worker  |     4 | +0.6% | +1.3% |  +0.4% | -0.5% (-0.7% to +0.1%) |          -0.1% |
|       48 | `22.0.x-dev` | Classic |     4 | -0.1% | -1.0% |  +2.0% |  -0.3% (-0.3% to 0.0%) |           0.0% |
|       48 | `22.0.x-dev` | Worker  |     4 |  0.0% | -0.3% |  -0.8% | -0.2% (-0.9% to +0.4%) |           0.0% |
|      120 | `2.0.56`     | Classic |     4 | +0.1% | -1.2% |  -1.5% | +0.3% (-0.4% to +1.1%) |          +0.3% |
|      120 | `2.0.56`     | Worker  |     4 | +0.2% | +2.9% |  -2.9% | +0.4% (-0.6% to +1.0%) |          -0.1% |
|      120 | `22.0.x-dev` | Classic |     4 |  0.0% | +0.2% |  +0.3% | -0.3% (-0.5% to +0.4%) |           0.0% |
|      120 | `22.0.x-dev` | Worker  |     4 | -0.3% | -0.7% | +14.2% | -0.1% (-1.0% to +1.1%) |          +0.4% |

In classic mode, the current releases used less server CPU time in 13 of 24 comparisons and had a lower p95 in 11 of 24.
In worker mode, the current releases used less server CPU time in 10 of 23 comparisons and had a lower p95 in 12 of 23.
The largest median p99 increase occurred on Yii `22.0.x-dev` in worker mode at 120 requests/s (+14.2%).

## What the application does

Each `GET /orders?page=2` restores the signed-in user, checks access and loads 20 orders with customer names. The
controller adds the amounts and increments a session counter. A Yii view renders escaped names, the table, the total, a
page link and a form with a CSRF token.

For user 1, both `:id` and `:uid` are `1`. Page 2 contains orders 780 through 761 in descending order, totaling
2,121,170 cents.

```sql
SELECT id, display_name
FROM bench_users
WHERE id = :id;

SELECT o.id, o.reference, o.total_cents, c.name AS customer
FROM bench_orders o
JOIN bench_customers c ON c.id = o.customer_id
WHERE o.user_id = :uid
ORDER BY o.id DESC
LIMIT 20 OFFSET 20;
```

During separate functional checks, PostgreSQL's `pg_stat_statements` recorded one call to each query for the page. The
first returned one row and the second returned 20. SQL tracing was off during timing.

### Data and state

Each deployment started with a fresh PostgreSQL database. We seeded the tables with `generate_series` starting at ID 1.
The formulas below determine every row.

| Table             |    Rows | Values for ID `i`                                                                               |
| ----------------- | ------: | ----------------------------------------------------------------------------------------------- |
| `bench_users`     |     256 | `Team {i} & <Co>`                                                                               |
| `bench_customers` |  20,000 | `Café {i} & <North>`                                                                            |
| `bench_orders`    | 204,800 | 800 orders per user, `user_id = 1 + floor((i - 1) / 800)`, `customer_id = 1 + (37 * i) % 20000` |

An order reference is `ORD-` followed by the eight-digit, zero-padded ID. Each amount is
`total_cents = 500 + (137 * i) % 250000`. The seed created indexes on `(user_id, id DESC)` and `(customer_id)`, then ran
`ANALYZE` on all three tables.

PostgreSQL `18.7` used a 512 MiB tmpfs data directory, 96 MiB of shared buffers, `max_connections=40`,
`max_parallel_workers_per_gather=0` and `jit=off`. We kept `fsync`, synchronous commit and full-page writes on.

Valkey `9.1.2` stored sessions in database 0 and Yii cache entries in database 1 through Predis `2.4.1`. It used
`noeviction`, a 128 MiB limit and no persistence. The session handler used a 1,440-second lifetime, a 15-second
exclusive lease and a three-second acquisition timeout. Yii used strict session IDs, HttpOnly cookies and
`SameSite=Lax`. The bridge sent cookies with native PHP cookie emission off. Schema caching was enabled. Every orders
request ran the queries. A separate route exercised cache misses and hits.

## Software

| Component                    | Version      | Revision                                                                                                                                                                                                                       |
| ---------------------------- | ------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Yii                          | `2.0.56`     | [`01d2550b0f`](https://github.com/yiisoft/yii2/commit/01d2550b0fd1b8e3d63711bbeaead3994cef90a3) (source), [`be7a5f214c`](https://github.com/yiisoft/yii2-framework/commit/be7a5f214cd932e5fb6269f745dd38459c6e9665) (Composer) |
| Yii                          | `22.0.x-dev` | [`08aae928b0`](https://github.com/yiisoft/yii2/commit/08aae928b0b6642db1d2a70c2dc705289b447cde) (framework directory)                                                                                                          |
| `yii2-extensions/rapira`     | `0.2.0`      | [`838528b081`](https://github.com/yii2-extensions/rapira/commit/838528b081b195f3f2e97b0a9aff4bfe9f138042)                                                                                                                      |
| `yii2-extensions/psr-bridge` | `0.7.0`      | [`06f97906d8`](https://github.com/yii2-extensions/psr-bridge/commit/06f97906d8e3fe021a94c426ef616aa1533ea708)                                                                                                                  |
| `yii2-extensions/rapira`     | `0.1.3`      | [`83b6475357`](https://github.com/yii2-extensions/rapira/commit/83b6475357f6cb05737de593243a6f5fad8d39f4)                                                                                                                      |
| `yii2-extensions/psr-bridge` | `0.6.2`      | [`d93c531f1a`](https://github.com/yii2-extensions/psr-bridge/commit/d93c531f1ab64e9e679ab2b90a782b2a7e195ac2)                                                                                                                  |
| `httpsoft/http-message`      | `1.1.6`      | [`f6c88e2189`](https://github.com/httpsoft/http-message/commit/f6c88e2189b9f75f10dfaeb0a85c56ea04a53c19)                                                                                                                       |
| `rapira/contract`            | `0.12.0`     | [`1cfb65b356`](https://github.com/rapira-rs/contract/commit/1cfb65b3560e83e9f2830317a7903736a9eb4f27)                                                                                                                          |
| `rapira/http`                | `0.1.9`      | [`c84bc83f00`](https://github.com/rapira-rs/http-php/commit/c84bc83f003f1b7f745add95c3b30e0509f7346f)                                                                                                                          |

We used the same PHP `8.5.14` ZTS production image for both Yii versions and both release pairs. The application ran on
Debian Trixie with `YII_ENV=prod` and `YII_DEBUG=false`. PHP used a 256 MiB memory limit and 256 MiB of OPcache, with
JIT and timestamp validation off. The application, PostgreSQL and Valkey images were pinned by digest.

```text
ghcr.io/yii2-extensions/rapira@sha256:f3bd9daad32d904c1354f7f648cb5708157564fe71a4e789d76e8f4b07685794
postgres@sha256:5bf055c7e002b432aea71501b03b09c53097f68e4456a87529efb48637fae579
valkey/valkey@sha256:48332870af354a799964c0012ae1194a0bf2bf894eb508f945810596dc2d8d11
```

### Server configuration

The Rapira pool used `public/index.php`, two threads and `max_requests=1000`. We set `http.pool.mode` explicitly and
verified it inside the application. Both modes used the same PSR-17 factories, static middleware and `info` log level.
The server executable's SHA-256 was `3c5b55ae18e428e3ad286dd1e1bb7958d56b77d4d9569fa5ff610ce1a947ab78`.

- **Classic** started Yii for every request. PHP shutdown flushed the logger, so the bridge used `flushLogger=false` to
  avoid a second flush. Rapira
  [ignores the worker limit](https://github.com/rapira-rs/rapira/blob/v0.12.0/crates/sapi/src/start.rs#L94-L98) in this
  mode.
- **Worker** reused the application. PSR Bridge retained the database and cache components across requests and flushed
  the logger during finalization.

[Rapira's pool](https://github.com/rapira-rs/rapira/blob/v0.12.0/crates/sapi/src/start.rs#L21-L29) adds a random offset
of 1 to 500 requests to the configured worker limit. The
[worker loop](https://github.com/rapira-rs/rapira/blob/v0.12.0/crates/sapi/src/worker/mod.rs#L215-L228) uses the
resulting limit of 1,001 to 1,500 requests for each new application on that thread. We recorded application starts and
Linux thread IDs. In classic mode, a new application means the entry script ran again. It does not tell us whether the
server also reset the thread. Timings include any worker restarts during a run.

## Host and load generator

A Ryzen 5 5600X with six cores, twelve logical CPUs and 15.5 GiB of usable RAM ran Omarchy Linux `7.3.11-2-omarchy` and
Docker `29.10.2` with cgroup v2. The assigned CPUs used `amd-pstate-epp` with the `powersave` governor and boost off.
SMT siblings remained available to the desktop.

| Process        | Logical CPUs | Memory limit |
| -------------- | ------------ | -----------: |
| Rapira and PHP | 2, 3         |    1,536 MiB |
| PostgreSQL     | 1            |      768 MiB |
| Valkey         | 0            |      256 MiB |
| Load generator | 4, 5         |         Host |
| Observer       | 0            |         Host |

Service containers had a limit of 384 tasks and no swap. The observer ran PHP `8.5.13` CLI. We paused optional desktop
workloads, checked for competing jobs and required 30 consecutive quiet seconds before starting the series.

### Request schedule

The [wrkx client](https://github.com/devhands-io/wrkx/tree/bec57539360771bedc2fc63a48e3746f1b7a9975) used eight threads
and eight persistent HTTP/1.1 connections to loopback, identity encoding and a five-second timeout. For each run we
signed in through the form with 96 accounts, kept separate cookies, checked the accounts six at a time and waited for
three quiet seconds.

The Lua script scheduled request `i`, starting at zero, for `floor(i × 1,000,000 / rate)` microseconds after the start
on a monotonic clock. It selected user `1 + i % 96` and allowed one request in flight per connection. We sent 16 seconds
of warmup traffic at the target rate and added 250 ms to every subsequent scheduled time. We then measured for 30
seconds. The 19, 48 and 120 requests/s runs scheduled 570, 1,440 and 3,600 measured requests respectively.

The runner supplied the loopback URL, request rate and Lua environment. It set the client time limit (`duration`) to 55
seconds for a measured run and 28 seconds for a pilot. The Lua script stopped sending once it reached the scheduled
request count.

```sh
taskset -c 4,5 ./wrk -t 8 -c 8 -a 4,5,4,5,4,5,4,5 -d "${duration}s" -R "$rate" --timeout 5s -U -s orders.lua "$url/orders?page=2"
```

The wrkx executable's SHA-256 was `c50eda2b9620f670af3980bdd852ad07650bc06b62c0d233459b60f21a0d0e1d`. The application
fixture and Lua driver are private. To generate equivalent traffic, you would also need to implement the page, session
handling and scheduling rules above.

### Order and pairing

One deployment ran at a time. For Yii `2.0.56`, A and B are current classic and worker, G and E previous classic and
worker. For Yii `22.0.x-dev`, C and D are current classic and worker, H and F previous classic and worker. The middle
rate used the reverse order.

| Block | Rates in order (requests/s) | First and third rates | Middle rate     |
| ----: | --------------------------- | --------------------- | --------------- |
|     1 | 48, 19, 120                 | A B E G H F D C       | C D F H G E B A |
|     2 | 120, 19, 48                 | C D F H G E B A       | A B E G H F D C |
|     3 | 19, 48, 120                 | E B A G H C D F       | F D C H G A B E |
|     4 | 120, 48, 19                 | F D C H G A B E       | E B A G H C D F |

## Validation

Each case passed 57 HTTP checks. We verified the loaded code, PHP settings and two simultaneous executors. Six requests
sharing one session raised its counter from 1 to 7 without a lost update. Six independent sessions kept separate state.
We also sent 2,112 requests to the orders page per case to check how often Yii started. An additional 3,072 requests per
worker case forced at least one restart even if both threads drew the maximum limit. We checked the range and confirmed
that completed lifetimes on a given thread had the same request count.

At each rate, the client rejected ten deliberately incorrect responses. A separate static endpoint served 3,420
responses of 128 KiB at 180 requests/s to check client capacity.

The first lifecycle check assumed a worker would stop after exactly 1,000 requests. One handled 1,225. We set that check
aside and verified the native limits before running any pilots. Each of the 24 qualifying pilots used a full warmup and
three seconds of traffic. We repeated one pilot after excluding it for host swap activity. Setup, checks, pilots and
warmups are outside the results. We admitted 95 of 97 measured attempts. One of the 96 planned windows had no valid
attempt. We compared only complete pairs.

### Excluded attempts

We excluded the following two attempts from the results and the CSV. All 4,170 responses to measured requests in these
attempts passed the HTTP status and body checks. The retry at 120 requests/s passed on a fresh deployment. In the final
run, one client thread fell behind during warmup. The server log confirmed that two warmup requests crossed into the
measurement. The runner stopped before the final session check. That failure ruled out a retry.

| Block | Target/s | Yii      | Adapter | Mode   | Attempt | Reason                                                                                                                  |
| ----: | -------: | -------- | ------- | ------ | ------- | ----------------------------------------------------------------------------------------------------------------------- |
|     3 |      120 | `2.0.56` | `0.1.3` | Worker | First   | 4 pages swapped in, 1,150 out                                                                                           |
|     4 |       19 | `2.0.56` | `0.1.3` | Worker | First   | 997.712 ms send delay during warmup. Two warmup requests crossed the boundary. Only 569 of 570 requests started on time |

### Which runs counted

- All eight client threads had to calibrate. Every request needed a valid HTTP 200 response with the expected user,
  visit count, page, rows, total and form. After the run we checked all 96 counters and confirmed that a guest still had
  no access. The session store had to show no evictions or outstanding leases.
- Transport errors, overlapping requests for one session, unfinished warmup traffic and a growing backlog invalidated a
  run. Each server event had to fit a client request interval.
- Dispatch lag had to stay below one request interval, with p99 at most 2 ms. Adjacent sends had to be at least a
  quarter interval apart. The clock drift limit was 10 ms.
- We rejected background activity above 0.85 CPU cores, temperature at or above 83 °C, client CPU use at or above 80% on
  either assigned CPU, throttling and out-of-memory events. Limits were 4,096 pages swapped in, 1,024 swapped out and
  200 ms of I/O pressure per second.
- We allowed one fresh deployment after an isolated timing or telemetry failure if the responses and final session
  checks passed. Slow valid runs stayed in the sample.

## Measurement limits

CPU time includes kernel work. We read `cpu.stat` deltas from the start of the measured interval through the cutoff, any
remaining responses and a 50 ms closing delay. The server and PHP shared a cgroup, so their individual CPU costs cannot
be separated. For each service we summed memory across processes once per second and took the median. Each service
needed at least 24 of 30 readings.

Linux `perf stat` counted user-mode cycles and instructions as a group on the initial processes and their descendants.
Counters had to start within 5 ms of the boundary and run at least 99% of the time. All counters reported full
scheduling coverage. Each request wrote a short lifecycle record to a memory-backed file. The CSV column
`server_limit_reached` counts completed worker lifetimes in a deployment, including setup and warmup. Classic has no
worker limit.

These are short local runs on warm data. At 19 requests/s, only five observations fall above the p99 rank in a run.
Treat small differences with care. The client shares the machine with the server, and these runs use plain HTTP over
loopback. Network distance, TLS, storage and connection reuse can all affect latency and CPU time.

[Back to documentation](../README.md#documentation)
