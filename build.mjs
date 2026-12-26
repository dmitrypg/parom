import { build, context } from "esbuild";
import { rm, writeFile } from "node:fs/promises";

const outdir = "public/build";
const manifest = {
  name: "manifest",
  setup(b) {
    b.onEnd(async ({ metafile, errors }) => {
      if (errors.length) return;
      const map = {};
      for (const [file, { entryPoint, cssBundle }] of Object.entries(metafile.outputs)) {
        if (entryPoint === "assets/client.jsx") {
          map["client.js"] = "/" + file.replace("public/", "");
          map["client.css"] = "/" + cssBundle.replace("public/", "");
        }
        if (entryPoint === "assets/easyadmin-qr.jsx") {
          map["easyadmin-qr.js"] = "/" + file.replace("public/", "");
          if (cssBundle) map["easyadmin-qr.css"] = "/" + cssBundle.replace("public/", "");
        }
      }
      await writeFile(outdir + "/manifest.json", JSON.stringify(map, null, 2));
    });
  },
};
const options = {
  entryPoints: ["assets/client.jsx", "assets/easyadmin-qr.jsx"],
  bundle: true,
  minify: true,
  splitting: true,
  format: "esm",
  outdir,
  entryNames: "[name]-[hash]",
  metafile: true,
  loader: { ".woff2": "file" },
  external: ["/coast.svg"],
  define: { "process.env.NODE_ENV": '"production"' },
  logLevel: "info",
  plugins: [manifest],
};

await rm(outdir, { recursive: true, force: true });
if (process.argv.includes("--watch")) await (await context(options)).watch();
else await build(options);
