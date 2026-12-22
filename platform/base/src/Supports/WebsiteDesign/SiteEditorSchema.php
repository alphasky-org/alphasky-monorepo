<?php
namespace Alphasky\Base\Supports\WebsiteDesign;

use Alphasky\Page\Models\Page;
use Illuminate\Support\Facades\{DB,Validator};
use RuntimeException;

/** Only registered controls backed by approved, non-credential model fields. */
final class SiteEditorSchema
{
    public static function describe($model): array
    {
        $page=$model instanceof Page;
        $form=$page?\Alphasky\Page\Forms\PageForm::class:\Alphasky\Member\Forms\MemberForm::class;
        $allowed=$page?['name','description','template','image','status']:['first_name','last_name','phone','dob','description','status'];
        $fields=[];$values=[];
        foreach($form::createFromModel($model)->getFields() as $key=>$field){
            if(!in_array($key,$allowed,true)||!array_key_exists($key,$model->getAttributes()))continue;
            $type=match(class_basename($field->getType())){
                'TextareaField'=>'textarea','MediaImageField'=>'image','SelectField'=>'select',
                'TextField'=>'text','PhoneNumberField'=>'tel','DatePickerField'=>'date',default=>null,
            };
            if(!$type)continue;
            $options=[];
            foreach($field->getOption('choices',[])?:[] as $id=>$title){
                if(is_scalar($title)||$title instanceof \Stringable)$options[]=['value'=>(string)$id,'label'=>strip_tags((string)$title)];
            }
            if($type==='select'&&!$options)continue;
            $label=strip_tags((string)$field->getOption('label',$key));
            $fields[]=['name'=>$key,'label'=>$label,'type'=>$type,'options'=>$options,'required'=>(bool)$field->getOption('required',false)];
            $values[$key]=(string)$model->getRawOriginal($key);
        }
        return ['version'=>1,'fields'=>$fields,'values'=>$values];
    }

    public static function changes($model, array $input): array
    {
        if(!$input)return [];
        $rules=[];
        foreach(self::describe($model)['fields'] as $field){
            $key=$field['name'];
            $rules[$key]=match($field['type']){
                'select'=>['sometimes',\Illuminate\Validation\Rule::in(array_column($field['options'],'value'))],
                'date'=>['nullable','date_format:Y-m-d','before_or_equal:today'],
                'image'=>['nullable','string','max:500','regex:~^(?!.*\\.\\.)[a-zA-Z0-9/_ .-]+$~D'],
                default=>[($field['required']||in_array($key,['name','first_name','last_name']))?'filled':'nullable','string',
                    'max:'.match($key){'description'=>400,'phone'=>30,'name'=>120,default=>100},'not_regex:/[<>]/'],
            };
        }
        if(array_diff_key($input,$rules))throw new RuntimeException('invalid_block_fields');
        $values=Validator::make($input,$rules)->validate();
        if($model instanceof Page && isset($values['status']) && $values['status']!=='published' && (int)theme_option('homepage_id')===(int)$model->id)throw new RuntimeException('page_changed');
        return $values;
    }

    public static function member($record): array
    {
        $form=self::describe($record);
        $row=$record->only(['id','first_name','last_name','email','created_at']);
        return $row+['form'=>$form,'version'=>hash('sha256',json_encode([$row,$form['values']],JSON_THROW_ON_ERROR))];
    }

    public static function saveMember(array $input):void
    {
        DB::transaction(function()use($input){
            $m=\Alphasky\Member\Models\Member::query()->lockForUpdate()->findOrFail($input['id']);
            if(!hash_equals(self::member($m)['version'],$input['version']))throw new RuntimeException('record_changed');
            foreach(self::changes($m,$input['member_changes']) as $key=>$value)$m->{$key}=$value;
            $m->saveOrFail();
        });
    }
}
