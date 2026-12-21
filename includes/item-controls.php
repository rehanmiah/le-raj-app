<?php
function chilli(int $level): string { return $level===2?'🌶️🌶️':'🌶️'; }
function binIcon(): string { return '<svg aria-hidden="true" width="16" height="18" viewBox="0 0 20 22" fill="none" stroke="currentColor" stroke-width="2"><path d="M2 5h16M7 5V2h6v3M4 5l1 15h10l1-15M8 8v9M12 8v9"/></svg>'; }
function itemControls(array $item,string $option='',?int $explicitSpice=null,bool $aggregate=false,bool $optionRow=false): void {
 global $page;
 $id=(string)$item['id']; $spice=$explicitSpice??Basket::selectedSpice($id,$option);
 $quantity=0;
 if($aggregate) {foreach($_SESSION['basket'] as $line) if($line['id']===$id) $quantity+=$line['quantity'];}
 else $quantity=$_SESSION['basket'][Basket::key($id,$option,$spice)]['quantity']??0;
 $label=$item['name'].($optionRow?' · '.$item['optionLabel']:'');
 $target=url($page,$page==='product'?['id'=>$id]:[]);
 $controlId=substr(hash('sha256',json_encode([$page,$id,$option,$explicitSpice])),0,20);
 ?>
 <form method="post" action="<?= e($target) ?>" class="item-controls" data-inline data-control-id="<?= e($controlId) ?>">
 <?= csrf() ?>
 <?php foreach(['action'=>'item-control','id'=>$id,'option'=>$option,'spice'=>$spice,'aggregate'=>$aggregate?'1':'0','returnPage'=>$page,'category'=>is_string($_GET['category']??null)?$_GET['category']:'','q'=>is_string($_GET['q']??null)?$_GET['q']:''] as $key=>$value): ?><input type="hidden" name="<?= e($key) ?>" value="<?= e($value) ?>"><?php endforeach ?>
 <button class="chilli-control <?= $spice===0?'regular':'' ?>" name="operation" value="spice" aria-label="<?= e('Change spice for '.$label.': '.['Regular','Hot','Xtra Hot'][$spice]) ?>" title="<?= e(['Regular','Hot','Xtra Hot'][$spice].' — tap to change') ?>"><span aria-hidden="true"><?= chilli($spice) ?></span></button>
 <div class="quantity-control <?= $quantity===0?'is-empty':'' ?>">
 <?php if($quantity>0): ?><button name="operation" value="decrease" class="quantity-icon" aria-label="<?= e(($quantity===1?'Remove ':'Decrease quantity of ').$label) ?>"><?= $quantity===1?binIcon():'<span aria-hidden="true">−</span>' ?></button><output aria-label="<?= e('Quantity of '.$label) ?>"><?= e($quantity) ?></output><?php endif ?>
 <?php if($aggregate): ?><a class="<?= $quantity?'quantity-icon':'mobile-add' ?>" data-options href="<?= e(url('product',['id'=>$id])) ?>" aria-label="<?= e('Choose options for '.$label) ?>"><?= $quantity?'+':'Select' ?></a>
 <?php else: ?><button name="operation" value="increase" class="<?= $quantity?'quantity-icon':($optionRow?'option-add':'mobile-add') ?>" aria-label="<?= e(($quantity?'Increase quantity of ':'Add ').$label) ?>"><?= $quantity||$optionRow?'<span aria-hidden="true">+</span>':'Add' ?></button><?php endif ?>
 </div></form>
<?php }
