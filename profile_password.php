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

define('LEXIGLOT_PATH', './');

if (isset($_GET['user_id']) and !preg_match('/^\d+$/', $_GET['user_id']))
{
  http_response_code(500);
  die('Error');
}

include(LEXIGLOT_PATH . 'include/common.inc.php');

if (!is_admin())
{
  http_response_code(500);
  die('Error');
}

// +-----------------------------------------------------------------------+
// | SAVE PASSWORD
// +-----------------------------------------------------------------------+

if (isset($_POST['save_password']))
{
  if (strlen($_POST['password_new']) < 8)
  {
    array_push($page['errors'], 'Password too short. 8 chars minimum. <a href="javascript:history.back();">Go Back</a>.');
    $template->close('messages');
  }

  $query = '
UPDATE '.USERS_TABLE.'
  SET '.$conf['user_fields']['password'].' = "'.$conf['pass_convert']($_POST['password_new']).'"
  WHERE '.$conf['user_fields']['id'].' = '.$_GET['user_id'].'
;';
  $db->query($query);

  array_push($page['infos'], 'Password reset. <a href="admin.php?page=users">Back to users manager</a>.');
}

// +-----------------------------------------------------------------------+
// | OUTPUT
// +-----------------------------------------------------------------------+
$template->close('profile_password');
?>