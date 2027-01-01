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

defined('LEXIGLOT_PATH') or die ('Hacking attempt!');

require_once( LEXIGLOT_PATH .'include/smarty/libs/Smarty.class.php');


class Template
{
  private $smarty;
  private $output = '';
  private $files = array();
  
  private $html_head_elements = array();
  private $html_style = '';
  private $scripts = array();
  private $footer_script = '';
  private $css_by_priority = array();

  /** @const string */
  const COMBINED_SCRIPTS_TAG = '<!-- COMBINED_SCRIPTS -->';
  /** @var ScriptLoader */
  var $scriptLoader;

  /** @const string */
  const COMBINED_CSS_TAG = '<!-- COMBINED_CSS -->';
  /** @var CssLoader */
  var $cssLoader;
  
  
  function __construct()
  {
    // init Smarty
    $this->scriptLoader = new ScriptLoader;
    $this->cssLoader = new CssLoader;
    $this->smarty = new Smarty();
    
    // default configuration
    $this->smarty->debugging = false;
    $this->smarty->compile_check = true;
    $this->smarty->force_compile = false;
    $this->smarty->setTemplateDir(TEMPLATE_PATH);
    $this->smarty->compile_id = crc32(TEMPLATE_PATH.SALT_KEY);
    
    // compile directory
    $compile_dir = DATA_LOCATION . 'templates_c';
    mkgetdir($compile_dir);
    $this->smarty->setCompileDir($compile_dir);
    
    // custom blocks and functions
    $this->smarty->registerPlugin('block', 'html_head', array($this, 'block_html_head') );
    $this->smarty->registerPlugin('block', 'html_style', array($this, 'block_html_style') );
    $this->smarty->registerPlugin('block', 'footer_script', array($this, 'block_footer_script') );

    // $this->smarty->register_block('html_head', array(&$this, 'block_html_head') );
    // $this->smarty->register_block('html_style', array(&$this, 'block_html_style') );
    // $this->smarty->register_block('footer_script', array(&$this, 'block_footer_script') );
    
    $this->smarty->registerPlugin('function', 'combine_script', array($this, 'func_combine_script') );
    $this->smarty->registerPlugin('function', 'get_combined_scripts', array($this, 'func_get_combined_scripts') );
    $this->smarty->registerPlugin('function', 'combine_css', array($this, 'func_combine_css') );
    $this->smarty->registerPlugin('compiler', 'get_combined_css', array($this, 'func_get_combined_css') );

    // $this->smarty->register_function('combine_script', array(&$this, 'func_combine_script') );
    // $this->smarty->register_function('get_combined_scripts', array(&$this, 'func_get_combined_scripts') );
    // $this->smarty->register_function('combine_css', array(&$this, 'func_combine_css') );
    // $this->smarty->register_function('get_combined_css', array(&$this, 'func_get_combined_css') );
    
    $this->smarty->registerPlugin('function', 'ui_message', array($this, 'func_ui_message') );
    $this->smarty->registerPlugin('function', 'concat', array($this, 'func_concat') );
    $this->smarty->registerPlugin('function', 'append', array($this, 'func_append') );

    // $this->smarty->register_function('ui_message', array(&$this, 'func_ui_message') );
    // $this->smarty->register_function('concat', array(&$this, 'func_concat') );
    // $this->smarty->register_function('append', array(&$this, 'func_append') );
    
    $TemplateAdapter = new TemplateAdapter();
    $this->assign('lex', $TemplateAdapter);
  }
  
  /**
   * Deletes all compiled templates.
   */
  function delete_compiled_templates()
  {
    $save_compile_id = $this->smarty->compile_id;
    $this->smarty->compile_id = null;
    $this->smarty->clearCompiledTemplate();
    $this->smarty->compile_id = $save_compile_id;
  }
  
  /**
   * Sets the template filename for handle.
   */
  function set_filename($handle, $filename)
  {
    return $this->set_filenames(array($handle=> $filename));
  }

  /**
   * Sets the template filenames for handles. $filename_array should be a
   * hash of handle => filename pairs.
   */
  function set_filenames($filename_array)
  {
    if (!is_array($filename_array))
    {
      return false;
    }
    
    reset($filename_array);
    while(list($handle, $filename) = each($filename_array))
    {
      if (is_null($filename))
      {
        unset($this->files[$handle]);
      }
      else
      {
        $this->files[$handle] = $filename;
      }
    }
    return true;
  }
  
  /**
   * Assigns a value to template variable
   * http://www.smarty.net/manual/en/api.assign.php
   */
  function assign($tpl_var, $value=null)
  {
    $this->smarty->assign($tpl_var, $value);
  }
  
  /**
   * Inserts the compiled code for $handle as the value of $varname in the
   * root-level. This can be used to effectively include a template in the
   * middle of another template.
   * This is equivalent to assign($varname, $this->parse($handle, true))
   */
  function assign_var_from_handle($varname, $handle)
  {
    $this->assign($varname, $this->parse($handle, true));
  }
  
  /**
   * Appends a value to a template array
   * http://www.smarty.net/manual/en/api.append.php
   */
  function append($tpl_var, $value=null, $merge=false)
  {
    $this->smarty->append($tpl_var, $value, $merge);
  }
  
  /**
   * Appends a string to an existing variable assignment with the same name.
   */
  function concat($tpl_var, $value)
  {
    if (!empty($value))
    {
      $old_val = &$this->smarty->getTemplateVars($tpl_var);
      if (isset($old_val))
      {
        $old_val.= $value;
      }
      else
      {
        $this->assign($tpl_var, $value);
      }
    }
  }
  
  /** 
   * Clears a variable assignement
   * http://www.smarty.net/manual/en/api.clear_assign.php
   */
  function clear_assign($tpl_var)
  {
    $this->smarty->clear_assign($tpl_var);
  }
  
  /** 
   * Gets a template variable
   * http://www.smarty.net/manual/en/api.get_template_vars.php
   */
  function get_template_vars($name=null)
  {
    return $this->smarty->getTemplateVars($name);
  }
  
  /**
   * Load the file for the handle, eventually compile the file and run the compiled
   * code. This will add the output to the results or return the result if $return
   * is true.
   */
  function parse($handle, $return=false)
  {
    if (!isset($this->files[$handle]))
    {
      trigger_error("Template->parse(): Couldn't load template file for handle $handle", E_USER_ERROR);
    }

    // $this->smarty->assign('ROOT_URL', get_root_url());

    $v = $this->smarty->fetch($this->files[$handle]);
    if ($return)
    {
      return $v;
    }
    else
    {
      $this->output.= $v;
    }
  }
  
  /**
   * Adds page header and sends the output to the browser
   */
  function flush()
  {
    if (!$this->scriptLoader->did_head())
    {
      $pos = strpos( $this->output, self::COMBINED_SCRIPTS_TAG );
      if ($pos !== false)
      {
          $scripts = $this->scriptLoader->get_head_scripts();
          $content = array();
          foreach ($scripts as $script)
          {
              $content[]=
                  '<script type="text/javascript" src="'
                  . self::make_script_src($script)
                  .'"></script>';
          }

          $this->output = substr_replace( $this->output, implode( "\n", $content ), $pos, strlen(self::COMBINED_SCRIPTS_TAG) );
      } //else maybe error or warning ?
    }

    $css = $this->cssLoader->get_css();

    $content = array();
    foreach( $css as $combi )
    {
      $href = embellish_url(get_root_url().$combi->path);
      if ($combi->version !== false)
        $href .= '?v' . ($combi->version ? $combi->version : date('YmdHis'));
      // trigger the event for eventual use of a cdn
      // $href = trigger_change('combined_css', $href, $combi);
      $content[] = '<link rel="stylesheet" type="text/css" href="'.$href.'">';
    }
    $this->output = str_replace(self::COMBINED_CSS_TAG,
        implode( "\n", $content ),
        $this->output );
    $this->cssLoader->clear();

    if ( count($this->html_head_elements) || strlen($this->html_style) )
    {
      $search = "\n</head>";
      $pos = strpos( $this->output, $search );
      if ($pos !== false)
      {
        $rep = "\n".implode( "\n", $this->html_head_elements );
        if (strlen($this->html_style))
        {
          $rep.='<style type="text/css">'.$this->html_style.'</style>';
        }
        $this->output = substr_replace( $this->output, $rep, $pos, 0 );
      } //else maybe error or warning ?
      $this->html_head_elements = array();
      $this->html_style = '';
    }

    echo $this->output;
    $this->output='';
  }
  // function flush()
  // {     
  //   if (isset($this->files['header']))
  //   {
  //     $this->output = $this->parse('header', true) . $this->output;
  //   }
  //   if (isset($this->files['footer']))
  //   {
  //     $this->output.= $this->parse('footer');
  //   }
    
  //   if (count($this->html_head_elements) )
  //   {
  //     $search = "\n</head>";
  //     $pos = strpos($this->output, $search);
  //     if ($pos !== false)
  //     {
  //       $rep = "\n" . implode("\n", $this->html_head_elements);
  //       $this->output = substr_replace($this->output, $rep, $pos, 0);
  //     }
  //     $this->html_head_elements = array();
  //   }

  //   echo $this->output;
  //   $this->output = '';
  // }
  
  /**
   * Prepares, parses end sends the page and exits the script
   */
  function close($handle)
  {
    include(LEXIGLOT_PATH . 'include/page_commons.inc.php');
    $this->set_filename($handle, $handle.'.tpl');
    $template->parse($handle);
    $template->flush();
    exit;
  }

  /**
   * Allows to add content just before </head> element in the output 
   * after the head has been parsed.
   */
  function block_html_head($params, $content)
  {
    $content = trim($content);
    if (!empty($content))
    {
      $this->html_head_elements[] = $content;
    }
  }

  /**
   * Allows to add <style> element in the output 
   * after the head has been parsed.
   */
  function block_html_style($params, $content)
  {
    $content = trim($content);
    if (!empty($content))
    {
      $this->html_style .= $content;
    }
  }
  
  /**
   * Includes a Javascript file in the current page.
   * param id - required
   * param path - required - the path to js file RELATIVE to piwigo root dir
   * param load - optional - header|footer, default header
   */
  function func_combine_script($params)
  {
    if (!isset($params['id']))
    {
      trigger_error("combine_script: missing 'id' parameter", E_USER_ERROR);
    }
    if (!isset($params['path']))
    {
      trigger_error("combine_script: missing 'path' parameter", E_USER_ERROR);
    }
    if (isset($params['load']))
    {
      if (!in_array($params['load'], array('footer','header')))
      {
        trigger_error("combine_script: invalid 'load' parameter", E_USER_ERROR);
      }
    }
    else
    {
      $params['load'] = 'header';
    }
    
    $this->scripts[ $params['load'] ][ $params['id'] ] = $params['path'];
  }
  
  /**
   * Add inline Javascript to the page
   */
  // function block_footer_script($params, $content)
  // {
  //   $content = trim($content);
  //   if (!empty($content))
  //   {
  //     $this->footer_scripts.= $content . "\n";
  //   }
  // }
  /**
   * The "footer_script" block allows to add runtime script in the HTML page.
   *
   * @param array $params
   *    - require (optional) comma separated list of script ids
   * @param string $content
   */
  function block_footer_script($params, $content)
  {
    $content = isset($content) ? trim($content) : '';
    if ( !empty($content) )
    { // second call

      $this->scriptLoader->add_inline(
        $content,
        empty($params['require']) ? array() : explode(',', $params['require'])
      );
    }
  }

  /**
   * Returns <script> tags for loaded Javascript files
   * param load - required - header|footer
   */
  function func_get_combined_scripts($params)
  {
    if (!isset($params['load']))
    {
      trigger_error("get_combined_scripts: missing 'load' parameter", E_USER_ERROR);
    }
    
    $content = array();
    
    if (!empty($this->scripts[ $params['load'] ]))
    {
      foreach ($this->scripts[ $params['load'] ] as $id => $path)
      {
        $content[] = '<script type="text/javascript" src="'. $path . '"></script>';
      }
    }
    
    if ( $params['load'] == 'footer' and !empty($this->footer_scripts) )
    {
      $content[] = '<script type="text/javascript">' ."\n". $this->footer_scripts ."\n". '</script>';
    }

    return implode("\n", $content);
  }
  
  /**
   * Includes CSS stylesheet file in the current page.
   * param path - required - the path to CSS file RELATIVE to piwigo root dir
   */
  function func_combine_css($params)
  {
    if (empty($params['path']))
    {
      fatal_error('combine_css missing path');
    }

    if (!isset($params['id']))
    {
      $params['id'] = md5($params['path']);
    }

    $this->cssLoader->add($params['id'], $params['path'], isset($params['version']) ? $params['version'] : 0, (int)@$params['order'], (bool)@$params['template']);
  }

  // function func_combine_css($params)
  // {
  //   if (empty($params['path']))
  //   {
  //     trigger_error("func_combine_css: missing 'path' parameter", E_USER_ERROR);
  //   }
  //   if (empty($params['rank']))
  //   {
  //     $params['rank'] = 50;
  //   }
    
  //   $this->css_by_priority[ $params['rank'] ][] = $params['path'];
  // }

  /**
   * Returns <link> tags for loaded CSS files
   */
  function func_get_combined_css($params)
  {
    $content = array();
    
    ksort($this->css_by_priority);
    foreach ($this->css_by_priority as $files)
    {
      foreach ($files as $path)
      {
        $content[] = '<link type="text/css" rel="stylesheet" media="all" href="'. $path .'">';
      }
    }
    
    if (strlen($this->html_style))
    {
      $content[] = '<style type="text/css">'.$this->html_style.'</style>';
      $this->html_style = '';
    }

    return implode("\n", $content);
  }
  
    
  /**
   * Displays a message with jQuery UI style
   * param content - required
   * param type - optional - default 'highlight'
   * param icon - optional - default 'bullet'
   * param style - optional - additional css
   */
  function func_ui_message($params)
  {
    if (!isset($params['content']))
    {
      trigger_error("ui_message: missing 'content' parameter", E_USER_ERROR);
    }
    
    if (empty($params['type']))
    {
      $params['type'] = 'highligh';
    }
    if (empty($params['icon']))
    {
      $params['type'] = 'bullet';
    }
    
    return '
<div class="message ui-state-'. $params['type'] .'" '.(!empty($params['style'])?'style="'.$params['style'].'"':null).'>
  <span class="ui-icon ui-icon-'. $params['icon'] .'"></span>
  '. $params['content'] .'
</div>';
  }
  
  /**
   * Concatenates a variable
   * param var - required
   * param value - required
   */
  function func_concat($params)
  {
    if (!isset($params['var']))
    {
      trigger_error("concat: missing 'var' parameter", E_USER_ERROR);
    }
    if (empty($params['value']))
    {
      return;
    }
    
    $this->concat($params['var'], $params['value']);
  }
  
  /**
   * Appends a value to a template array
   * param var - required
   * param value - required
   */
  function func_append($params)
  {
    if (!isset($params['var']))
    {
      trigger_error("append: missing 'var' parameter", E_USER_ERROR);
    }
    if (empty($params['value']))
    {
      return;
    }
    
    $this->append($params['var'], $params['value']);
  }
}


/**
 * adapter for core functiosn access from the template
 */
class TemplateAdapter
{
  function language_name($lang, $force=false)
  {
    return get_language_name($lang, $force);
  }
  
  function language_flag($lang)
  {
    return get_language_flag($lang);
  }
  
  function language_url($lang)
  {
    return get_language_url($lang);
  }
  
  function language_rank($lang)
  {
    return get_language_rank($lang);
  }
  
  function project_name($proj)
  {
    return get_project_name($proj);
  }
  
  function project_url($proj)
  {
    return get_project_url($proj);
  }
  
  function project_rank($proj)
  {
    return get_project_rank($proj);
  }
  
  function username($user)
  {
    return get_username($user);
  }
  
  function user_status($user=null)
  {
    return get_user_status($user);
  }
  
  function user_url($user)
  {
    return get_user_url($user);
  }
  
  function is_admin()
  {
    return is_admin();
  }
  
  function is_manager()
  {
    return is_manager();
  }
}


/**
 * A Combinable represents a JS or CSS file ready for cobination and minification.
 */
class Combinable
{
  /** @var string */
  public $id;
  /** @var string */
  public $path;
  /** @var string */
  public $version;
  /** @var bool */
  public $is_template;

  /**
   * @param string $id
   * @param string $path
   * @param string $version
   */
  function __construct($id, $path, $version=0)
  {
    $this->id = $id;
    $this->set_path($path);
    $this->version = $version;
    $this->is_template = false;
  }

  /**
   * @param string $path
   */
  function set_path($path)
  {
    if (!empty($path))
      $this->path = $path;
  }

  /**
   * @return bool
   */
  function is_remote()
  {
    return url_is_remote($this->path) || strncmp($this->path, '//', 2)==0;
  }
}

/**
 * Implementation of Combinable for JS files.
 */
final class Script extends Combinable
{
  /** @var int 0,1,2 */
  public $load_mode;
  /** @var array */
  public $precedents;
  /** @var array */
  public $extra;

  /**
   * @param int 0,1,2
   * @param string $id
   * @param string $path
   * @param string $version
   * @param array $precedents
   */
  function __construct($load_mode, $id, $path, $version=0, $precedents=array())
  {
    parent::__construct($id, $path, $version);
    $this->load_mode = $load_mode;
    $this->precedents = $precedents;
    $this->extra = array();
  }
}

/**
 * Implementation of Combinable for CSS files.
 */
final class Css extends Combinable
{
  /** @var int */
  public $order;

  /**
   * @param string $id
   * @param string $path
   * @param string $version
   * @param int $order
   */
  function __construct($id, $path, $version=0, $order=0)
  {
    parent::__construct($id, $path, $version);
    $this->order = $order;
  }
}


/**
 * Manages a list of CSS files and combining them in a unique file.
 */
class CssLoader
{
  /** @param Css[] */
  private $registered_css;
  /** @param int used to keep declaration order */
  private $counter;

  function __construct()
  {
    $this->clear();
  }

  function clear()
  {
    $this->registered_css = array();
    $this->counter = 0;
  }

  /**
   * @return Combinable[] array of combined CSS.
   */
  function get_css()
  {
    uasort($this->registered_css, array('CssLoader', 'cmp_by_order'));
    $combiner = new FileCombiner('css', $this->registered_css);
    return $combiner->combine();
  }

  /**
   * Callback for CSS files sorting.
   */
  private static function cmp_by_order($a, $b)
  {
    return $a->order - $b->order;
  }

  /**
   * Adds a new file, if a file with the same $id already exsists, the one with
   * the higher $order or higher $version is kept.
   *
   * @param string $id
   * @param string $path
   * @param string $version
   * @param int $order
   * @param bool $is_template
   */
  function add($id, $path, $version=0, $order=0, $is_template=false)
  {
    if (!isset($this->registered_css[$id]))
    {
      // costum order as an higher impact than declaration order
      $css = new Css($id, $path, $version, $order*1000+$this->counter);
      $css->is_template = $is_template;
      $this->registered_css[$id] = $css;
      $this->counter++;
    }
    else
    {
      $css = $this->registered_css[$id];
      if ($css->order<$order*1000 || version_compare($css->version, $version)<0)
      {
        unset($this->registered_css[$id]);
        $this->add($id, $path, $version, $order, $is_template);
      }
    }
  }
}


/**
 * Manage a list of required scripts for a page, by optimizing their loading location (head, footer, async)
 * and later on by combining them in a unique file respecting at the same time dependencies.
 */
class ScriptLoader
{
  /** @var Script[] */
  private $registered_scripts;
  /** @var string[] */
  public $inline_scripts;

  /** @var bool */
  private $did_head;
  /** @var bool */
  private $head_done_scripts;
  /** @var bool */
  private $did_footer;

  private static $known_paths = array(
      'core.scripts' => 'themes/default/js/scripts.js',
      'jquery' => 'themes/default/js/jquery.min.js',
      'jquery.ui' => 'themes/default/js/ui/minified/jquery.ui.core.min.js',
      'jquery.ui.effect' => 'themes/default/js/ui/minified/jquery.ui.effect.min.js',
    );

  private static $ui_core_dependencies = array(
      'jquery.ui.widget' => array('jquery'),
      'jquery.ui.position' => array('jquery'),
      'jquery.ui.mouse' => array('jquery', 'jquery.ui', 'jquery.ui.widget'),
    );

  function __construct()
  {
    $this->clear();
  }

  function clear()
  {
    $this->registered_scripts = array();
    $this->inline_scripts = array();
    $this->head_done_scripts = array();
    $this->did_head = $this->did_footer = false;
  }

  /**
   * @return bool
   */
  function did_head()
  {
    return $this->did_head;
  }

  /**
   * @return Script[]
   */
  function get_all()
  {
    return $this->registered_scripts;
  }

  /**
   * @param string $code
   * @param string[] $require
   */
  function add_inline($code, $require)
  {
    !$this->did_footer || trigger_error("Attempt to add inline script but the footer has been written", E_USER_WARNING);
    if(!empty($require))
    {
      foreach ($require as $id)
      {
        if(!isset($this->registered_scripts[$id]))
          $this->load_known_required_script($id, 1) or fatal_error("inline script not found require $id");
        $s = $this->registered_scripts[$id];
        if($s->load_mode==2)
          $s->load_mode=1; // until now the implementation does not allow executing inline script depending on another async script
      }
    }
    $this->inline_scripts[] = $code;
  }

  /**
   * @param string $id
   * @param int $load_mode
   * @param string[] $require
   * @param string $path
   * @param string $version
   */
  function add($id, $load_mode, $require, $path, $version=0, $is_template=false)
  {
    if ($this->did_head && $load_mode==0)
    {
      trigger_error("Attempt to add script $id but the head has been written", E_USER_WARNING);
    }
    elseif ($this->did_footer)
    {
      trigger_error("Attempt to add script $id but the footer has been written", E_USER_WARNING);
    }
    if (! isset( $this->registered_scripts[$id] ) )
    {
      $script = new Script($load_mode, $id, $path, $version, $require);
      $script->is_template = $is_template;
      self::fill_well_known($id, $script);
      $this->registered_scripts[$id] = $script;

      // Load or modify all UI core files
      if ($id == 'jquery.ui' and $script->path == self::$known_paths['jquery.ui'])
      {
        foreach (self::$ui_core_dependencies as $script_id => $required_ids)
          $this->add($script_id, $load_mode, $required_ids, null, $version);
      }

      // Try to load undefined required script
      foreach ($script->precedents as $script_id)
      {
        if (! isset( $this->registered_scripts[$script_id] ) )
          $this->load_known_required_script($script_id, $load_mode);
      }
    }
    else
    {
      $script = $this->registered_scripts[$id];
      if (count($require))
      {
        $script->precedents = array_unique( array_merge($script->precedents, $require) );
      }
      $script->set_path($path);
      if ($version && version_compare($script->version, $version)<0 )
        $script->version = $version;
      if ($load_mode < $script->load_mode)
        $script->load_mode = $load_mode;
    }
  }

  /**
   * Returns combined scripts loaded in header.
   *
   * @return Combinable[]
   */
  function get_head_scripts()
  {
    self::check_load_dep($this->registered_scripts);
    foreach( array_keys($this->registered_scripts) as $id )
    {
      $this->compute_script_topological_order($id);
    }

    uasort($this->registered_scripts, array('ScriptLoader', 'cmp_by_mode_and_order'));

    foreach( $this->registered_scripts as $id => $script)
    {
      if ($script->load_mode > 0)
        break;
      if ( !empty($script->path) )
        $this->head_done_scripts[$id] = $script;
      else
        trigger_error("Script $id has an undefined path", E_USER_WARNING);
    }
    $this->did_head = true;
    return self::do_combine($this->head_done_scripts, 0);
  }

  /**
   * Returns combined scripts loaded in footer.
   *
   * @return Combinable[]
   */
  function get_footer_scripts()
  {
    if (!$this->did_head)
    {
      self::check_load_dep($this->registered_scripts);
    }
    $this->did_footer = true;
    $todo = array();
    foreach( $this->registered_scripts as $id => $script)
    {
      if (!isset($this->head_done_scripts[$id]))
      {
        $todo[$id] = $script;
      }
    }

    foreach( array_keys($todo) as $id )
    {
      $this->compute_script_topological_order($id);
    }

    uasort($todo, array('ScriptLoader', 'cmp_by_mode_and_order'));

    $result = array( array(), array() );
    foreach( $todo as $id => $script)
    {
     if (!is_string($script->load_mode)) $result[$script->load_mode-1][$id] = $script;
    }
    return array( self::do_combine($result[0],1), self::do_combine($result[1],2) );
  }

  /**
   * @param Script[] $scripts
   * @param int $load_mode
   * @return Combinable[]
   */
  private static function do_combine($scripts, $load_mode)
  {
    $combiner = new FileCombiner('js', $scripts);
    return $combiner->combine();
  }

  /**
   * Checks dependencies among Scripts.
   * Checks that if B depends on A, then B->load_mode >= A->load_mode in order to respect execution order.
   *
   * @param Script[] $scripts
   */
  private static function check_load_dep($scripts)
  {
    global $conf;
    do
    {
      $changed = false;
      foreach( $scripts as $id => $script)
      {
        $load = $script->load_mode;
        foreach( $script->precedents as $precedent)
        {
          if ( !isset($scripts[$precedent] ) )
            continue;
          if ( $scripts[$precedent]->load_mode > $load )
          {
            $scripts[$precedent]->load_mode = $load;
            $changed = true;
          }
          if ($load==2 && $scripts[$precedent]->load_mode==2 && ($scripts[$precedent]->is_remote() or !$conf['template_combine_files']) )
          {// we are async -> a predecessor cannot be async unlesss it can be merged; otherwise script execution order is not guaranteed
            $scripts[$precedent]->load_mode = 1;
            $changed = true;
          }
        }
      }
    }
    while ($changed);
  }

  /**
   * Fill a script dependancies with the known jQuery UI scripts.
   *
   * @param string $id in FileCombiner::$known_paths
   * @param Script $script
   */
  private static function fill_well_known($id, $script)
  {
    if ( empty($script->path) && isset(self::$known_paths[$id]))
    {
      $script->path = self::$known_paths[$id];
    }
    if ( strncmp($id, 'jquery.', 7)==0 )
    {
      $required_ids = array('jquery');

      if ( strncmp($id, 'jquery.ui.effect-', 17)==0 )
      {
        $required_ids = array('jquery', 'jquery.ui.effect');

        if ( empty($script->path) )
          $script->path = dirname(self::$known_paths['jquery.ui.effect'])."/$id.min.js";
      }
      elseif ( strncmp($id, 'jquery.ui.', 10)==0 )
      {
        if ( !isset(self::$ui_core_dependencies[$id]) )
          $required_ids = array_merge(array('jquery', 'jquery.ui'), array_keys(self::$ui_core_dependencies));

        if ( empty($script->path) )
          $script->path = dirname(self::$known_paths['jquery.ui'])."/$id.min.js";
      }

      foreach ($required_ids as $required_id)
      {
        if ( !in_array($required_id, $script->precedents ) )
          $script->precedents[] = $required_id;
      }
    }
  }

  /**
   * Add a known jQuery UI script to loaded scripts.
   *
   * @param string $id in FileCombiner::$known_paths
   * @param int $load_mode
   * @return bool
   */
  private function load_known_required_script($id, $load_mode)
  {
    if ( isset(self::$known_paths[$id]) or strncmp($id, 'jquery.ui.', 10)==0  )
    {
      $this->add($id, $load_mode, array(), null);
      return true;
    }
    return false;
  }

  /**
   * Compute script order depending on dependencies.
   * Assigned to $script->extra['order'].
   *
   * @param string $script_id
   * @param int $recursion_limiter
   * @return int
   */
  private function compute_script_topological_order($script_id, $recursion_limiter=0)
  {
    if (!isset($this->registered_scripts[$script_id]))
    {
      trigger_error("Undefined script $script_id is required by someone", E_USER_WARNING);
      return 0;
    }
    $recursion_limiter<5 or fatal_error("combined script circular dependency");
    $script = $this->registered_scripts[$script_id];
    if (isset($script->extra['order']))
      return $script->extra['order'];
    if (count($script->precedents) == 0)
      return ($script->extra['order'] = 0);
    $max = 0;
    foreach( $script->precedents as $precedent)
      $max = max($max, $this->compute_script_topological_order($precedent, $recursion_limiter+1) );
    $max++;
    return ($script->extra['order'] = $max);
  }

  /**
   * Callback for scripts sorter.
   */
  private static function cmp_by_mode_and_order($s1, $s2)
  {
    $ret = intval($s1->load_mode) - intval($s2->load_mode);
    if ($ret) return $ret;

    $ret = $s1->extra['order'] - $s2->extra['order'];
    if ($ret) return $ret;

    if ($s1->extra['order']==0 and ($s1->is_remote() xor $s2->is_remote()) )
    {
      return $s1->is_remote() ? -1 : 1;
    }
    return strcmp($s1->id,$s2->id);
  }
}


/**
 * Allows merging of javascript and css files into a single one.
 */
final class FileCombiner
{
  /** @var string 'js' or 'css' */
  private $type;
  /** @var bool */
  private $is_css;
  /** @var Combinable[] */
  private $combinables;

  /**
   * @param string $type 'js' or 'css'
   * @param Combinable[] $combinables
   */
  function __construct($type, $combinables=array())
  {
    $this->type = $type;
    $this->is_css = $type=='css';
    $this->combinables = $combinables;
  }

  /**
   * Deletes all combined files from cache directory.
   */
  static function clear_combined_files()
  {
    $dir = opendir(LEXIGLOT_PATH.PWG_COMBINED_DIR);
    while ($file = readdir($dir))
    {
      if ( get_extension($file)=='js' || get_extension($file)=='css')
        unlink(LEXIGLOT_PATH.PWG_COMBINED_DIR.$file);
    }
    closedir($dir);
  }

  /**
   * @param Combinable|Combinable[] $combinable
   */
  function add($combinable)
  {
    if (is_array($combinable))
    {
      $this->combinables = array_merge($this->combinables, $combinable);
    }
    else
    {
      $this->combinables[] = $combinable;
    }
  }

  /**
   * @return Combinable[]
   */
  function combine()
  {
    global $conf;
    $force = false;
    if (is_admin() && ($this->is_css || !$conf['template_compile_check']) )
    {
      $force = (isset($_SERVER['HTTP_CACHE_CONTROL']) && strpos($_SERVER['HTTP_CACHE_CONTROL'], 'max-age=0') !== false)
        || (isset($_SERVER['HTTP_PRAGMA']) && strpos($_SERVER['HTTP_PRAGMA'], 'no-cache'));
    }

    $result = array();
    $pending = array();
    $ini_key = $this->is_css ? array(get_absolute_root_url(false)): array(); //because for css we modify bg url;
    $key = $ini_key;

    foreach ($this->combinables as $combinable)
    {
      if ($combinable->is_remote())
      {
        $this->flush_pending($result, $pending, $key, $force);
        $key = $ini_key;
        $result[] = $combinable;
        continue;
      }
      elseif (false) // !$conf['template_combine_files'])
      {
        $this->flush_pending($result, $pending, $key, $force);
        $key = $ini_key;
      }

      $key[] = $combinable->path;
      $key[] = $combinable->version;
      if (true) // ^$conf['template_compile_check'])
        $key[] = filemtime( LEXIGLOT_PATH . $combinable->path );
      $pending[] = $combinable;
    }
    $this->flush_pending($result, $pending, $key, $force);
    return $result;
  }

  /**
   * Process a set of pending files.
   *
   * @param array &$result
   * @param array &$pending
   * @param string[] $key
   * @param bool $force
   */
  private function flush_pending(&$result, &$pending, $key, $force)
  {
    if (count($pending)>1)
    {
      $key = join('>', $key);
      $file = PWG_COMBINED_DIR . base_convert(hash("crc32b", $key), 16, 36) . '.' . $this->type;
      if ($force || !file_exists(LEXIGLOT_PATH.$file) )
      {
        $output = '';
        $header = '';
        foreach ($pending as $combinable)
        {
          $output .= "/*BEGIN $combinable->path */\n";
          $output .= $this->process_combinable($combinable, true, $force, $header);
          $output .= "\n";
        }
        $output = "/*BEGIN header */\n" . $header . "\n" . $output;
        mkgetdir( dirname(LEXIGLOT_PATH.$file) );
        file_put_contents( LEXIGLOT_PATH.$file, $output );
        @chmod(LEXIGLOT_PATH.$file, 0644);
      }
      $result[] = new Combinable("combi", $file, false);
    }
    elseif ( count($pending)==1)
    {
      $header = '';
      $this->process_combinable($pending[0], false, $force, $header);
      $result[] = $pending[0];
    }
    $key = array();
    $pending = array();
  }

  /**
   * Process one combinable file.
   *
   * @param Combinable $combinable
   * @param bool $return_content
   * @param bool $force
   * @param string $header CSS directives that must appear first in
   *                       the minified file (only used when
   *                       $return_content===true)
   * @return null|string
   */
  private function process_combinable($combinable, $return_content, $force, &$header)
  {
    global $conf;
    if ($combinable->is_template)
    {
      if (!$return_content)
      {
        $key = array($combinable->path, $combinable->version);
        if ($conf['template_compile_check'])
          $key[] = filemtime( LEXIGLOT_PATH . $combinable->path );
        $file = PWG_COMBINED_DIR . 't' . base_convert(hash("crc32b", implode(',', $key)), 16, 36) . '.' . $this->type;
        if (!$force && file_exists(LEXIGLOT_PATH.$file) )
        {
          $combinable->path = $file;
          $combinable->version = false;
          return;
        }
      }

      global $template;
      $handle = $this->type. '.' .$combinable->id;
      $template->set_filename($handle, realpath(LEXIGLOT_PATH.$combinable->path));
      // trigger_notify( 'combinable_preparse', $template, $combinable, $this); //allow themes and plugins to set their own vars to template ...
      $content = $template->parse($handle, true);

      if ($this->is_css)
        $content = self::process_css($content, $combinable->path, $header );
      else
        $content = self::process_js($content, $combinable->path );

      if ($return_content)
        return $content;
      file_put_contents( LEXIGLOT_PATH.$file, $content );
      $combinable->path = $file;
    }
    elseif ($return_content)
    {
      $content = file_get_contents(LEXIGLOT_PATH . $combinable->path);
      if ($this->is_css)
        $content = self::process_css($content, $combinable->path, $header );
      else
        $content = self::process_js($content, $combinable->path );
      return $content;
    }
  }

  /**
   * Process a JS file.
   *
   * @param string $js file content
   * @param string $file
   * @return string
   */
  private static function process_js($js, $file)
  {
    if (strpos($file, '.min')===false and strpos($file, '.packed')===false )
    {
      require_once(LEXIGLOT_PATH.'include/jshrink.class.php');
      try { $js = JShrink\Minifier::minify($js); } catch(Exception $e) {}
    }
    return trim($js, " \t\r\n;").";\n";
  }

  /**
   * Process a CSS file.
   *
   * @param string $css file content
   * @param string $file
   * @param string $header CSS directives that must appear first in
   *                       the minified file.
   * @return string
   */
  private static function process_css($css, $file, &$header)
  {
    $css = self::process_css_rec($css, dirname($file), $header);
    if (strpos($file, '.min')===false and version_compare(PHP_VERSION, '5.2.4', '>='))
    {
      require_once(LEXIGLOT_PATH.'include/cssmin.class.php');
      $css = CssMin::minify($css, array('Variables'=>false));
    }
    // $css = trigger_change('combined_css_postfilter', $css);
    return $css;
  }

  /**
   * Resolves relative links in CSS file.
   *
   * @param string $css file content
   * @param string $dir
   * @param string $header CSS directives that must appear first in
   *                       the minified file.
   * @return string
   */
  private static function process_css_rec($css, $dir, &$header)
  {
    static $PATTERN_URL = "#url\(\s*['|\"]{0,1}(.*?)['|\"]{0,1}\s*\)#";
    static $PATTERN_IMPORT = "#@import\s*['|\"]{0,1}(.*?)['|\"]{0,1};#";

    if (preg_match_all($PATTERN_URL, $css, $matches, PREG_SET_ORDER))
    {
      $search = $replace = array();
      foreach ($matches as $match)
      {
        if ( !url_is_remote($match[1]) && $match[1][0] != '/' && strpos($match[1], 'data:image/')===false)
        {
          $relative = $dir . "/$match[1]";
          $search[] = $match[0];
          $replace[] = 'url('.embellish_url(get_absolute_root_url(false).$relative).')';
        }
      }
      $css = str_replace($search, $replace, $css);
    }

    if (preg_match_all($PATTERN_IMPORT, $css, $matches, PREG_SET_ORDER))
    {
      $search = $replace = array();
      
      foreach ($matches as $match)
      {
        $search[] = $match[0];
        
        if (
          strpos($match[1], '..') !== false // Possible attempt to get out of Piwigo's dir
          or strpos($match[1], '://') !== false // Remote URL
          or !is_readable(LEXIGLOT_PATH . $dir . '/' . $match[1])
          )
        {
          // If anything is suspicious, don't try to process the
          // @import. Since @import need to be first and we are
          // concatenating several CSS files, remove it from here and return
          // it through $header.
          $header .= $match[0];
          $replace[] = '';
        }
        else
        {
          $sub_css = file_get_contents(LEXIGLOT_PATH . $dir . "/$match[1]");
          $replace[] = self::process_css_rec($sub_css, dirname($dir . "/$match[1]"), $header);
        }
      }
      $css = str_replace($search, $replace, $css);
    }
    return $css;
  }
}

?>