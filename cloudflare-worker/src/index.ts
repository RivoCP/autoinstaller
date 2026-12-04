export interface Env {
  GITHUB_REPO: string;
  DEFAULT_BRANCH: string;
}

const INSTALL_SCRIPT = (repo: string, branch: string): string => `#!/usr/bin/env sh
# RivoCP Multi-Server AutoInstaller Bootstrap (https://get.rivocp.com)
# Usage:
#   curl -sSL https://get.rivocp.com | sh -s -- --role=all --use-php=8.5
#   curl -sSL https://get.rivocp.com | sh -s -- --role=web --use-php=8.5
#   curl -sSL https://get.rivocp.com | sh -s -- --role=mail
#   curl -sSL https://get.rivocp.com | sh -s -- --role=dns
#   curl -sSL https://get.rivocp.com | sh -s -- --role=db
#   curl -sSL https://get.rivocp.com | sh -s -- --role=ftp
set -eu

export ISPCONFIG_REPO="${repo}"
TMP_SCRIPT="$(mktemp /tmp/rivocp-ai.XXXXXX.sh)"
trap 'rm -f "$TMP_SCRIPT"' EXIT INT TERM

curl -fsSL "https://raw.githubusercontent.com/${repo}/${branch}/autoinstaller/ispc3-ai.sh" -o "$TMP_SCRIPT"
chmod 700 "$TMP_SCRIPT"
exec sh "$TMP_SCRIPT" "$@"
`;

export default {
  async fetch(request: Request, env: Env): Promise<Response> {
    const url = new URL(request.url);
    const repo = env.GITHUB_REPO || 'RivoCP/rivocp';
    const branch = env.DEFAULT_BRANCH || 'main';

    if (url.pathname === '/health') {
      return Response.json({ status: 'ok', service: 'get.rivocp.com', repo });
    }

    if (url.pathname === '/' || url.pathname === '/install.sh') {
      return new Response(INSTALL_SCRIPT(repo, branch), {
        status: 200,
        headers: {
          'content-type': 'text/x-shellscript; charset=utf-8',
          'cache-control': 'public, max-age=300',
          'x-content-type-options': 'nosniff',
        },
      });
    }

    return new Response('Not Found\n', { status: 404 });
  },
};
