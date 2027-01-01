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
 
defined('LEXIGLOT_PATH') or die('Hacking attempt!'); 


/**
 * commit a file or directory
 * @param string local path
 * @param text description
 * @param array credentials (svn_user, svn_password)
 * @return array
 */
function svn_commit($file, $message, $info)
{
  global $conf;

  // $file is the path to the language directory
  $project_dir = dirname($file);
  $language = basename($file);

  // cd ./local/glowing_enigma2
  // && git add <dir>
  // && git commit -m "<message>"
  // && git push
  // && git status
  // 2>&1

  $cmd = 'cd '.escapeshellarg($project_dir);
  $cmd.= ' && git add -- '.escapeshellarg($language);
  $cmd.= ' && git commit -m '.escapeshellarg($message);
  $cmd.= ' && git pull --rebase';
  $cmd.= ' && git push';
  $cmd.= ' && git status';
  $cmd.= ' 2>&1';
  // echo $cmd.'<br>'; exit();
  lexiglot_writelog('function='.__FUNCTION__.', cmd = '.$cmd);

  exec($cmd, $out);

  echo '<pre>'; print_r($out); echo '</pre>';
  foreach ($out as $out_line)
  {
    lexiglot_writelog('function='.__FUNCTION__.', out = '.$out_line);
  }
  
  if (($i = array_pos('#\s*[a-f0-9]+\.\.[a-f0-9]+\s+#', $out, false, true)) !== false)
  {
    $level = 'success';
    $msg = $out[$i];
  }
  // [main e2c069c] Update tr_TR, thanks to plg
  // [translation ca918b302] Update en_US, thanks to hannah
  else if (($i = array_pos('#\[\w+ [a-f0-9]{7,}\] #', $out, false, true)) !== false)
  {
    $level = 'success';
    $msg = $out[$i];
  }
  else if (($i = array_pos('nothing to commit', $out)) !== false)
  {
    $level = 'success';
    $msg = $out[$i];
  } 
  else
  {
    $level = 'error';
    $msg = 'An unknown error occured';
    var_dump($out);
  }
  
  return array('level'=>$level, 'msg'=>$msg);
}

/**
 * checkout a file or directory
 * @param string server path
 * @param string local path
 * @param array credentials (svn_user, svn_password)
 * @param mixed revision
 * @return array
 */
function svn_checkout($server, $local, $info, $revision='HEAD')
{
  global $conf;

  $checkout_dir = basename($local);
  $local_dir = dirname(dirname($local));
  $gitrepo_path = $local_dir.'/git_repositories/'.$checkout_dir;
  $cwd = getcwd();

  // $checkout_dir = glowing_enigma2
  // git clone -n --depth=1 --filter=tree:0 git@github.com:plegall/glowing-enigma.git/ ./git_repositories/glowing_enigma2
  // && cd ./git_repositories/glowing_enigma2
  // && git sparse-checkout set --no-cone language
  // && git checkout
  // && cd /var/www/piwigo.org/translate
  // && cd ./local
  // && ln -s ./git_repositories/glowing_enigma2/language ./local/glowing_enigma2
  // 2>&1 

  $cmd = 'git clone -n --depth=1 --filter=tree:0 -- '.escapeshellarg($server).' '.escapeshellarg($gitrepo_path);
  $cmd.= ' && cd '.escapeshellarg($gitrepo_path);
  $cmd.= ' && git sparse-checkout set --no-cone language';
  $cmd.= ' && git checkout';
  $cmd.= ' && cd '.escapeshellarg($cwd);
  $cmd.= ' && cd '.escapeshellarg(dirname($local));
  $cmd.= ' && ln -s '.escapeshellarg('../git_repositories/'.$checkout_dir.'/language').' '.escapeshellarg($checkout_dir);
  $cmd.= ' 2>&1';
  // echo $cmd;
  
  exec($cmd, $out);

  if (($i = array_pos('Your branch is up to date with', $out)) !== false)
  {
    $level = 'success';
    $msg = $out[$i];
  }
  else
  {
    $level = 'error';
    $msg = 'An unknown error occured';
    var_dump($out);
  }
  
  return array('level'=>$level, 'msg'=>$msg);
}

/**
 * update a local repository
 * @param string local path
 * @param array credentials (svn_user, svn_password)
 * @param mixed revision
 * @return array
 */
function svn_update($local, $info, $revision='HEAD')
{
  global $conf;

  // print_r($info);

  $cmd = 'cd '.escapeshellarg($local);
  $cmd.= ' && git pull --rebase';
  $cmd.= ' && git status';
  $cmd.= ' 2>&1';

  lexiglot_writelog('function='.__FUNCTION__.', command = '.$cmd);
  $exec_return = exec($cmd, $out, $result_code);

  // Already up to date.

  if (($i = array_pos('Already up to date.', $out)) !== false)
  {
    $level = 'success';
    $msg = $out[$i];
  }
  else if (($i = array_pos('Your branch is up to date', $out)) !== false)
  {
    $level = 'success';
    $msg = $out[$i];
  }
  else
  {
    $level = 'error';
    $msg = 'An unknown error occured';
    var_dump($out);
  }
  
  return array('level'=>$level, 'msg'=>$msg);
}

/**
 * revert modifications done to a file or directory
 * @param string local path
 * @param bool recursive
 * @return array
 */
function svn_revert($file, $recursive=true)
{
  global $conf;

  // don't know exactly what has to be done here.
  return array('level'=>'success', 'msg'=>'nothing has been done');
}

/**
 * add file or directory,
 * @param string local path
 * @param bool recursive
 * @return array
 */
function svn_add($file, $recursive=false)
{
  return array('level'=>'success', 'msg'=>'nothing to do with Git');
}

/**
 * create and add a directory
 * @param string local path
 * @param bool recursive
 * @return array
 */
function svn_mkdir($path, $recursive=true)
{
  $cmd = 'mkdir '.escapeshellarg($path).' 2>&1';
  exec($cmd, $out);
  return array('level'=>'success', 'msg'=>'simple mkdir');
}

?>
