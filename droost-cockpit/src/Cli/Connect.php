<?php

declare(strict_types=1);

namespace Droost\Cockpit\Cli;

use Droost\Cockpit\Entity\Seat;
use Droost\Cockpit\Support\Json;

/**
 * What a person pastes into each host to sit it in a seat.
 *
 * Two ways in. Over stdio the host starts `cockpit mcp` itself, inside the
 * container that can reach the database: that is the local case, and it
 * needs no token, since whoever can start it can already reach the data.
 * Over HTTP the host posts to `/mcp` with the seat's bearer token: that is
 * the remote case, and the local one for a host that speaks HTTP. Claude's
 * custom connectors post to `/mcp` too, and sign in as a person instead of
 * holding a token (Connectors).
 */
final class Connect {

  /**
   * The text.
   *
   * @param \Droost\Cockpit\Entity\Seat $seat
   *   The seat.
   * @param string $url
   *   The cockpit's origin as the host reaches it, or '' for none.
   * @param string $token
   *   The seat's token, or '' to leave a placeholder.
   * @param string $container
   *   The docker container the stdio command runs in, or '' for none.
   * @param string $root
   *   Where the cockpit is installed, as the container sees it.
   */
  public static function text(Seat $seat, string $url, string $token, string $container, string $root): string {
    $name = 'droost-cockpit';
    $url = rtrim($url, '/');
    $token = $token !== '' ? $token : '<the seat\'s token>';
    $stdio = $container !== ''
      ? [
        'command' => 'docker',
        'args' => ['exec', '-i', $container, 'php', $root . '/bin/cockpit', 'mcp', '--seat=' . $seat->name],
      ]
      : ['command' => 'php', 'args' => [$root . '/bin/cockpit', 'mcp', '--seat=' . $seat->name]];
    $line = implode(' ', array_merge([$stdio['command']], $stdio['args']));

    $out = [];
    $out[] = sprintf('Seat %s (%s%s).', $seat->name, $seat->role, $seat->project === NULL ? ', every project' : '');
    $out[] = '';
    $out[] = '== Claude Desktop: Settings > Developer > Edit Config (claude_desktop_config.json), then restart it';
    $out[] = Json::pretty(['mcpServers' => [$name => $stdio]]);
    $out[] = '';
    $out[] = '== Codex (the desktop app and the CLI read the same file): ~/.codex/config.toml';
    $out[] = sprintf('[mcp_servers.%s]', $name);
    $out[] = sprintf('command = %s', Json::encode($stdio['command']));
    $out[] = sprintf('args = %s', Json::encode($stdio['args']));
    $out[] = '';
    $out[] = '== Claude Code, in a project';
    $out[] = sprintf('claude mcp add %s -- %s', $name, $line);
    if ($url !== '') {
      $out[] = '';
      $out[] = '== Over HTTP (a cockpit on another machine, or a host that speaks HTTP)';
      $out[] = 'Claude Code:';
      $out[] = sprintf('  claude mcp add --transport http %s %s/mcp --header "Authorization: Bearer %s"', $name, $url, $token);
      $out[] = 'Codex, ~/.codex/config.toml (the token in an environment variable, never in the file):';
      $out[] = sprintf('  [mcp_servers.%s]', $name);
      $out[] = sprintf('  url = "%s/mcp"', $url);
      $out[] = '  bearer_token_env_var = "DROOST_COCKPIT_TOKEN"';
      $out[] = '';
      $out[] = '== Claude (claude.ai and the desktop app): a custom connector that signs in as you';
      $out[] = sprintf('  Settings > Connectors > Add custom connector, with %s/mcp. Keep the sign-in settings', $url);
      $out[] = '  Claude finds, sign in on the cockpit\'s page with your own name and password, and say yes.';
      $out[] = '  No token is pasted: the app gets a seat of yours that reaches the projects you are in.';
      $out[] = '  Claude calls a connector from Anthropic\'s servers, so this works only when that address';
      $out[] = '  is public, https and on port 443 (a tunnel, for a cockpit on your own machine). Until';
      $out[] = '  then Claude Desktop uses the stdio command above.';
      $out[] = '';
      $out[] = '== droost in the project (its lever file names the variables, never the values)';
      $out[] = '  work_item:';
      $out[] = '    provider: droost_cockpit';
      $out[] = '    cockpit: { url_env: DROOST_COCKPIT_URL, token_env: DROOST_COCKPIT_TOKEN }';
      if ($container !== '') {
        $out[] = 'The add-on sets both variables in the web container, where droost runs.';
      }
      else {
        $out[] = sprintf('  export DROOST_COCKPIT_URL=%s', $url);
        $out[] = sprintf('  export DROOST_COCKPIT_TOKEN=%s', $token);
      }
    }
    $out[] = '';
    $out[] = '== Skills (optional): where things stand, keep watch, triage, review';
    $out[] = 'A host that loads skills picks these up by itself when what you say fits one.';
    $out[] = sprintf('They are in %s/skills; `cockpit skills` lists them and says where each host reads skills.', $root);
    $out[] = 'Without them the same four are this server\'s prompts, and its instructions say to keep watch.';
    return implode("\n", $out);
  }

}
