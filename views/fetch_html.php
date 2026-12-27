<?php
	$template = $this->getVar("template");
	//var_dump($template);die();
	$result_rows = $this->getVar("result_rows");
	$level = intval($this->getVar("level"));
	$finding_aid = (bool)$this->getVar("finding_aid");

	if(!function_exists("getTemplateForItem")) {
	    function getTemplateForItem($item, $template) {
	        $type = $item->get("ca_objects.type_id");
	        if(isset($template[$type]) && trim($template[$type])) {
	            $return = $template[$type];
	        } else {
	            $return = $template["_default"];
	        }
	        return $return;
	    }
	}
	
	$i=0;
	foreach($result_rows as $row) {
		$object_id = $row['object_id'];
		$t_item2 = isset($row['item']) ? $row['item'] : new ca_objects($object_id);

		$row_template = getTemplateForItem($t_item2, $template);
		if($row["numchildren"]>0) {
			$row_template = str_ireplace(
				"^expandButton",
				"<a onclick='expandHierarchy(".$object_id.",".($level+1).");' id='expandButton".$object_id."'><i class=\"far fa-plus-square\" aria-hidden=\"true\"></i>
</a>",
				$row_template
			);
		} else {
			$row_template = str_replace("^expandButton","<i class='far fa-square'></i>",$row_template);
		}

        $row_template = str_replace("^level",$level,$row_template);

        // Finding aid of the record and of what hangs from it, at any level: Word and PDF, produced from the template
        $wordButton = $pdfButton = "";
        if ($finding_aid) {
            $vs_name = htmlspecialchars((string)$t_item2->get("ca_objects.idno"), ENT_QUOTES, 'UTF-8');
            $wordButton = "<a href='".htmlspecialchars((string)ArchivesFindingAid::url($this->request, (int)$object_id, 'docx'), ENT_QUOTES, 'UTF-8')."' class='archivesFindingAid' id='wordButton".$object_id."' title='".htmlspecialchars(IdC::_t('Finding aid in Word'), ENT_QUOTES, 'UTF-8')."' aria-label='".htmlspecialchars(IdC::_t('Finding aid in Word'), ENT_QUOTES, 'UTF-8')." ".$vs_name."'><i class=\"far fa-file-word\" aria-hidden=\"true\"></i></a>";
            $pdfButton = "<a href='".htmlspecialchars((string)ArchivesFindingAid::url($this->request, (int)$object_id, 'pdf'), ENT_QUOTES, 'UTF-8')."' class='archivesFindingAid' id='pdfButton".$object_id."' target='_blank' title='".htmlspecialchars(IdC::_t('Finding aid in PDF'), ENT_QUOTES, 'UTF-8')."' aria-label='".htmlspecialchars(IdC::_t('Finding aid in PDF'), ENT_QUOTES, 'UTF-8')." ".$vs_name."'><i class=\"far fa-file-pdf\" aria-hidden=\"true\"></i></a>";
        }
        // a template written for the former print function: its print icon becomes the Word icon
        if (stripos($row_template, "^wordButton") === false) { $row_template = str_replace("^printButton", "^wordButton", $row_template); }
        $row_template = str_replace(array("^wordButton", "^pdfButton", "^printButton", "^exportButton"), array($wordButton, $pdfButton, "", ""), $row_template);

        $result = $t_item2->getWithTemplate($row_template);
		print $result."\n";
		print "<div id='hierarchyFor".$object_id."' class='hierarchyFor'></div>";
		$i++;
	}
