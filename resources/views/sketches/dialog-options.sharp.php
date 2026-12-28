@template
<Column name="options" spacing="12" padding="20" minSize="360 0">
    <Label font="13 bold">Compare the files by</Label>
    <RadioGroup name="way" :options="['Size and date', 'Content', 'Rules']" :selected="$way" @change="choose" />
    <Label name="hint" font="12">{{ $this->hint() }}</Label>
    <Checkbox name="deep" :checked="$deep" @change="deepen">Look in the folders inside</Checkbox>
    <Checkbox name="hidden" :checked="$hidden" :enabled="$deep" @change="fn (bool $on) => $this->hidden = $on">Hidden folders too</Checkbox>
    <TextInput name="name" :value="$name" placeholder="A name for this comparison" @change="fn (string $name) => $this->name = $name" />
    <Row name="buttons" spacing="8" fill="horizontal">
        <Spacer />
        <Button name="cancel" role="cancel">Cancel</Button>
        <Button name="start" role="default" @click="start">Start</Button>
    </Row>
</Column>
@endtemplate

@script
public int $way = 0;

public bool $deep = false;

public bool $hidden = false;

public string $name = '';

public function hint(): string
{
    return [
        'Quick: no file is opened.',
        'Every byte of every pair is read.',
        'Text that only looks different counts as the same.',
    ][$this->way];
}

public function choose(int $way): void
{
    $this->way = $way;
}

public function deepen(bool $on): void
{
    $this->deep = $on;
}

public function start(): void
{
    $this->answerDialog([
        'way' => $this->way,
        'deep' => $this->deep,
        'hidden' => $this->hidden,
        'name' => trim($this->name),
    ]);
}
@endscript
