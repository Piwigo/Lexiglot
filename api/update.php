<?php
// +-----------------------------------------------------------------------+
// | Lexiglot - A PHP based translation tool                               |
// +-----------------------------------------------------------------------+
// | Copyright(C) 2011-2013 Damien Sorel       http://www.strangeplanet.fr |
// +-----------------------------------------------------------------------+
// | This program is free software; you can redistribute it and/or modify  |
// | it under the terms of the GNU General Public License as published by  |
// | the Free Software Foundation                                          |
// |                                                                       |
// | This program is distributed in the hope that it will be useful, but   |
// | WITHOUT ANY WARRANTY; without even the implied warranty of            |
// | MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the GNU      |
// | General Public License for more details.                              |
// |                                                                       |
// | You should have received a copy of the GNU General Public License     |
// | along with this program; if not, write to the Free Software           |
// | Foundation, Inc., 59 Temple Place - Suite 330, Boston, MA 02111-1307, |
// | USA.                                                                  |
// +-----------------------------------------------------------------------+

/**
 * This page is called by a SVN hook to update a particular repository
 * Or by a cron job to update all repositories
 */

define('LEXIGLOT_PATH', '../');
define('IN_AJAX', 1);
include(LEXIGLOT_PATH . 'include/common.inc.php');

// specific repo
if (!empty($_REQUEST['repo']))
{
  if (!preg_match('~^https?://(piwigo\.org/svn/([0-9a-zA-Z_-]+/)*|github\.com/[0-9a-zA-Z_-]+/[0-9a-zA-Z_-]+)$~', $_REQUEST['repo']))
  {
    http_response_code(404);
    die('unexpected user input');
  }

  $query = '
SELECT id FROM '.PROJECTS_TABLE.'
  WHERE svn_url LIKE(\''.mres($_REQUEST['repo']).'%\')
    AND last_update < NOW() - INTERVAL 1 MINUTE
;';

  $repos = array_from_query($query, 'id');
}
// x oldest repos
else if (!empty($_REQUEST['auto']) && is_numeric($_REQUEST['auto']))
{
  $query = '
SELECT id FROM '.PROJECTS_TABLE.'
  WHERE last_update < NOW() - INTERVAL 1 HOUR
  ORDER BY last_update ASC
  LIMIT '.intval($_REQUEST['auto']).'
;';

  $repos = array_from_query($query, 'id');
}


if (!empty($repos))
{
  $updated_repo_ids = array();

  foreach ($repos as $repo_id)
  {
    if (!include_svn_or_git($conf['all_projects'][$repo_id]))
    {
      continue;
    }
    svn_update($conf['local_dir'].$repo_id, $conf['all_projects'][$repo_id]);
    lexiglot_writelog('api/update.php repo='.$repo_id);  
    $updated_repo_ids[] = $repo_id;
  }
  
  if (count($updated_repo_ids) > 0)
  {
    $query = '
UPDATE '.PROJECTS_TABLE.'
  SET last_update = NOW()
  WHERE id IN(\''.implode('\',\'', $updated_repo_ids).'\')
;';
    $db->query($query);
  }
}

?>
