/**
 * `pnpm i18n`: refresh the theme's translation files with WP-CLI.
 *
 *   pnpm i18n          all steps: pot, po, mo, php, json
 *   pnpm i18n:pot      make-pot  -> languages/_themedomain.pot
 *   pnpm i18n:po       update-po -> every languages/*.po
 *   pnpm i18n:mo       make-mo   -> languages/*.mo
 *   pnpm i18n:php      make-php  -> languages/*.l10n.php (loaded first, WP 6.5+)
 *   pnpm i18n:json     make-json -> languages/starwishx-<locale>-<md5>.json
 *   pnpm wp <args>     any WP-CLI command, same environment
 *
 * Finding WP-CLI, first match wins:
 * 1. WP_CLI env var: a command, e.g. a `wp` path or `php C:\bin\wp-cli.phar`.
 * 2. `wp` on PATH (Local's Site shell, CI, macOS/Linux setups).
 * 3. Windows + Local: "Open Site Shell" writes
 *    %APPDATA%\Local\ssh-entry\<siteId>.bat, which only sets a few env vars
 *    (PHPRC, MYSQL_HOME, WP_CLI_CONFIG_PATH) and prepends PHP, MySQL,
 *    WP-CLI and Composer to PATH. The entry whose `cd` path contains this
 *    theme is picked and its environment applied.
 *
 * Local rewrites that file each time the Site shell is opened: after
 * changing the site's PHP version, open the shell once more (a missing PATH
 * folder is reported). i18n commands don't load WordPress; database commands
 * through `pnpm wp` need the site running in Local.
 *
 * Block editor sources are TypeScript (editor.tsx, editor/item.tsx), which
 * make-pot does not read (WP-CLI 2.12 scans .js/.jsx only). The pot step
 * strips their types with Oxc (JSX and translator comments kept) into a temp
 * mirror, runs make-pot on it with --merge, and points the references back
 * at the real .ts/.tsx files. Line numbers in those references are the
 * stripped file's, so they can be a few lines off.
 *
 * Block editor JSON: core loads `starwishx-<locale>-<md5(path)>.json` where
 * path is the *bundle* block.json names (inc/blocks/<b>/build/editor.js),
 * but make-pot sees the sources. The json step maps each source onto its
 * bundle, following the block-editor lane in tools/build/lanes.ts.
 *
 * Runs directly on Node 26 (type stripping).
 *
 * File: tools/i18n.ts
 */

import { spawnSync } from "node:child_process";
import {
  existsSync,
  globSync,
  mkdirSync,
  mkdtempSync,
  readFileSync,
  readdirSync,
  rmSync,
  statSync,
  writeFileSync,
} from "node:fs";
import { tmpdir } from "node:os";
import { delimiter, dirname, join, resolve, sep } from "node:path";
import { transformSync } from "rolldown/experimental";
import { ROOT } from "./build/files.ts";

const LANG = "languages";
const POT = `${LANG}/_themedomain.pot`;
const DOMAIN = "starwishx";

/**
 * The TypeScript editor sources whose strings make-pot can't see: what the
 * block-editor lane bundles into each inc/blocks/<b>/build/editor.js.
 */
const TS_EDITOR_SOURCES = [
  "inc/blocks/*/editor.tsx",
  "inc/blocks/*/editor/**/*.{ts,tsx}",
];

type Env = Record<string, string | undefined>;

/** The PATH key as spelled in this env (Windows: usually `Path`). */
function pathKey(env: Env): string {
  return Object.keys(env).find((key) => key.toUpperCase() === "PATH") ?? "PATH";
}

function onPath(name: string, env: Env): boolean {
  const exts =
    process.platform === "win32"
      ? (env.PATHEXT ?? ".EXE;.CMD;.BAT").split(";")
      : [""];
  return (env[pathKey(env)] ?? "")
    .split(delimiter)
    .filter(Boolean)
    .some((dir) =>
      exts.some((ext) => existsSync(join(dir, name + ext.toLowerCase()))),
    );
}

/** Environment of Local's Site shell for the site holding this theme. */
function localEnv(base: Env): Env | null {
  if (process.platform !== "win32" || !base.APPDATA) return null;
  const dir = join(base.APPDATA, "Local", "ssh-entry");
  if (!existsSync(dir)) return null;

  // Trailing separator on both sides: …\starwish\ must not match …\starwishx\.
  const here = ROOT.toLowerCase() + sep;
  const entry = readdirSync(dir)
    .filter((name) => name.endsWith(".bat"))
    .map((name) => join(dir, name))
    .map((file) => ({ file, text: readFileSync(file, "utf8") }))
    .filter(({ text }) => {
      const cd = /^cd\s+"([^"]+)"/im.exec(text)?.[1];
      return (
        cd !== undefined && here.startsWith(resolve(cd).toLowerCase() + sep)
      );
    })
    .sort((a, b) => statSync(b.file).mtimeMs - statSync(a.file).mtimeMs)[0];
  if (!entry) return null;

  const env: Env = { ...base };
  const key = pathKey(env);
  for (const [, name = "", raw = ""] of entry.text.matchAll(
    /^set\s+([A-Za-z_]\w*)=(.*)$/gim,
  )) {
    const value = raw.trim().replace(/^"(.*)"$/, "$1");
    if (name.toUpperCase() === "PATH") {
      const folder = value.replace(/;%PATH%$/i, "");
      if (/sysnative/i.test(folder)) continue;
      if (!existsSync(folder)) {
        console.warn(
          `i18n: ${folder} (from ${entry.file}) does not exist; open the Site shell in Local again.`,
        );
      }
      env[key] = folder + delimiter + (env[key] ?? "");
    } else if (value === "") {
      delete env[name];
    } else {
      env[name] = value;
    }
  }
  return env;
}

function findWpCli(): { command: string; env: Env } {
  const base: Env = { ...process.env };
  if (base.WP_CLI) return { command: base.WP_CLI, env: base };
  if (onPath("wp", base)) return { command: "wp", env: base };
  const env = localEnv(base);
  if (env && onPath("wp", env)) return { command: "wp", env };
  console.error(
    "i18n: WP-CLI not found. Put `wp` on PATH, set WP_CLI, or open this site's Site shell in Local once so it writes its ssh-entry script.",
  );
  process.exit(1);
}

/** Quote an argument for the shell (cmd.exe or sh) when it needs it. */
function quote(arg: string): string {
  return /^[\w@+=:,./\\-]+$/.test(arg) ? arg : `"${arg.replace(/"/g, '\\"')}"`;
}

let wp: { command: string; env: Env } | undefined;

function run(args: string[]): void {
  wp ??= findWpCli();
  // A shell, so cmd.exe can run wp.bat (Node won't spawn .bat files without
  // one). One command string: args plus `shell: true` is deprecated (DEP0190).
  const result = spawnSync([wp.command, ...args.map(quote)].join(" "), {
    cwd: ROOT,
    env: wp.env,
    shell: true,
    stdio: "inherit",
  });
  if (result.error) {
    console.error(`i18n: ${result.error.message}`);
    process.exit(1);
  }
  if (result.status !== 0) process.exit(result.status ?? 1);
}

const poFiles = (): string[] =>
  readdirSync(join(ROOT, LANG)).filter((name) => name.endsWith(".po"));

/**
 * Source -> bundle map for make-json --use-map, from the PO references:
 * inc/blocks/<b>/editor.tsx and everything under inc/blocks/<b>/editor/ is
 * bundled into inc/blocks/<b>/build/editor.js. (view.ts is its own module.)
 */
function editorMap(): Record<string, string> {
  const map: Record<string, string> = {};
  for (const name of poFiles()) {
    const text = readFileSync(join(ROOT, LANG, name), "utf8");
    for (const line of text.split(/\r?\n/)) {
      if (!line.startsWith("#: ")) continue;
      for (const ref of line.slice(3).split(" ")) {
        const file = ref.replace(/:\d+$/, "");
        const block =
          /^inc\/blocks\/([^/]+)\/(?:editor\.tsx|editor\/[\w/.-]+\.tsx?)$/.exec(
            file,
          )?.[1];
        if (block) map[file] = `inc/blocks/${block}/build/editor.js`;
      }
    }
  }
  return map;
}

/**
 * Adds the TypeScript editor sources' strings to the POT: types stripped into
 * a temp mirror (same relative paths, .js), make-pot --merge on it, then the
 * references renamed back to the real files.
 */
function potFromTypeScript(): void {
  const sources = globSync(TS_EDITOR_SOURCES, { cwd: ROOT }).map((file) =>
    file.split(sep).join("/"),
  );
  if (!sources.length) return;

  // make-pot on a bare folder writes empty headers (no theme to read them
  // from), so the first run's header block is put back afterwards.
  const pot = join(ROOT, POT);
  const header = (text: string) => text.slice(0, text.search(/\r?\n\r?\n/));
  const themeHeader = header(readFileSync(pot, "utf8"));

  const dir = mkdtempSync(join(tmpdir(), "starwishx-pot-"));
  const real = new Map<string, string>();
  try {
    for (const file of sources) {
      const { code, errors } = transformSync(
        file,
        readFileSync(join(ROOT, file), "utf8"),
        { lang: file.endsWith(".tsx") ? "tsx" : "ts", jsx: "preserve" },
      );
      if (errors.length) {
        console.error(`i18n: ${file}: ${errors[0]?.message}`);
        process.exit(1);
      }
      const js = file.replace(/\.tsx?$/, ".js");
      real.set(js, file);
      mkdirSync(join(dir, dirname(js)), { recursive: true });
      writeFileSync(join(dir, js), code);
    }
    run([
      "i18n",
      "make-pot",
      dir,
      POT,
      `--domain=${DOMAIN}`,
      `--merge=${POT}`,
      "--skip-php",
      "--skip-blade",
      "--skip-block-json",
      "--skip-theme-json",
      "--skip-audit",
    ]);
  } finally {
    rmSync(dir, { recursive: true, force: true });
  }

  const merged = readFileSync(pot, "utf8");
  const text = (themeHeader + merged.slice(header(merged).length)).replace(
    /^#: .*$/gm,
    (line) =>
      line.replace(/(\S+\.js)(?=:\d+|\s|$)/g, (ref) => real.get(ref) ?? ref),
  );
  writeFileSync(pot, text);
}

const steps: Record<string, () => void> = {
  pot: () => {
    run([
      "i18n",
      "make-pot",
      ".",
      POT,
      `--domain=${DOMAIN}`,
      "--exclude=production,.void,tests,tools,inc/blocks/*/build",
    ]);
    potFromTypeScript();
  },
  // Directory destination: update-po takes one destination, file or folder.
  po: () => {
    if (poFiles().length) run(["i18n", "update-po", POT, LANG]);
  },
  mo: () => run(["i18n", "make-mo", LANG, LANG]),
  php: () => run(["i18n", "make-php", LANG, LANG]),
  json: () => {
    for (const name of readdirSync(join(ROOT, LANG))) {
      if (name.startsWith(`${DOMAIN}-`) && name.endsWith(".json"))
        rmSync(join(ROOT, LANG, name));
    }
    const map = editorMap();
    if (!Object.keys(map).length) return;
    const dir = mkdtempSync(join(tmpdir(), "starwishx-i18n-"));
    const file = join(dir, "map.json");
    try {
      writeFileSync(file, JSON.stringify(map, null, 2));
      // --no-purge: the default strips JS-only strings out of the .po file.
      run(["i18n", "make-json", LANG, LANG, "--no-purge", `--use-map=${file}`]);
    } finally {
      rmSync(dir, { recursive: true, force: true });
    }
  },
};

const argv = process.argv.slice(2);
const passthrough = argv.indexOf("--");
if (passthrough !== -1) {
  run(argv.slice(passthrough + 1));
} else {
  const names = argv.length ? argv : Object.keys(steps);
  const unknown = names.filter((name) => !(name in steps));
  if (unknown.length) {
    console.error(
      `i18n: unknown step ${unknown.join(", ")} (steps: ${Object.keys(steps).join(", ")})`,
    );
    process.exit(1);
  }
  for (const name of names) steps[name]?.();
}
