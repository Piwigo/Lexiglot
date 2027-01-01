<?php
$svn_type = preg_match('/^git@/', $page['project_info']['svn_url']) ? 'git' : 'svn';

if (defined('SVN_COMMANDS_LOADED'))
{
  if (SVN_COMMANDS_LOADED != $svn_type)
  {
    // we must skip this project
    array_push(
      $page['warnings'],
      'project '.$page['project_info']['id'].' is svn_type='.$svn_type.', while '.SVN_COMMANDS_LOADED.' is already loaded (and in conflict). Project skipped for now.'
    );
    continue;
  }
}
else
{
  define('SVN_COMMANDS_LOADED', $svn_type);
  include_once(LEXIGLOT_PATH . 'include/functions_'.SVN_COMMANDS_LOADED.'.inc.php');
}
